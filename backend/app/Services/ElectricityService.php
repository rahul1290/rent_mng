<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\BillItem;
use App\Models\ElectricityMeter;
use App\Models\ElectricityRate;
use App\Models\MeterEvent;
use App\Models\MeterReading;
use App\Models\MonthlyBill;
use App\Models\Room;
use App\Models\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ElectricityService
{
    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(AuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    /**
     * Resolve applicable electricity rate for a room on a given date or billing period.
     */
    public function resolveRate(Room $room, string $dateString, ?int $billingMonth = null, ?int $billingYear = null): float
    {
        $date = ($billingMonth !== null && $billingYear !== null)
            ? Carbon::create($billingYear, $billingMonth, 1)->endOfMonth()->toDateString()
            : Carbon::parse($dateString)->toDateString();

        $findRate = function ($scopeCallback) use ($date, $billingMonth, $billingYear) {
            if ($billingMonth !== null && $billingYear !== null) {
                $exact = ElectricityRate::where($scopeCallback)
                    ->where('billing_year', $billingYear)
                    ->where('billing_month', $billingMonth)
                    ->orderByDesc('id')
                    ->first();
                if ($exact) {
                    return $exact;
                }
            }

            return ElectricityRate::where($scopeCallback)
                ->where('effective_from', '<=', $date)
                ->where(function ($q) use ($date) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
                })
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        };

        $roomRate = $findRate(function ($q) use ($room) {
            $q->where('room_id', $room->id);
        });
        if ($roomRate) {
            return round((float) $roomRate->rate_per_unit, 2);
        }

        $propertyRate = $findRate(function ($q) use ($room) {
            $q->where('property_id', $room->property_id)->whereNull('room_id');
        });
        if ($propertyRate) {
            return round((float) $propertyRate->rate_per_unit, 2);
        }

        $ownerId = $room->property ? $room->property->owner_id : null;
        if ($ownerId) {
            $ownerRate = $findRate(function ($q) use ($ownerId) {
                $q->where('owner_id', $ownerId)->whereNull('property_id')->whereNull('room_id');
            });
            if ($ownerRate) {
                return round((float) $ownerRate->rate_per_unit, 2);
            }
        }

        if ($room->default_electricity_rate !== null) {
            return round((float) $room->default_electricity_rate, 2);
        }

        return $room->property ? round((float) $room->property->default_electricity_rate, 2) : 0.0;
    }

    /**
     * Retrieve the last approved meter reading value for physical meter continuity.
     */
    public function getLastApprovedReadingValue(ElectricityMeter $meter): float
    {
        $last = MeterReading::where('meter_id', $meter->id)
            ->where('status', 'approved')
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->first();

        return $last ? round((float) $last->current_reading, 2) : round((float) $meter->initial_reading, 2);
    }

    /**
     * Preview electricity units, charges, and maintenance amount before saving.
     */
    public function previewReading(
        ElectricityMeter $meter,
        float $currentReading,
        string $readingDate,
        ?float $previousOverride = null,
        ?float $rateOverride = null,
        float $maintenanceAmount = 0.0,
        ?int $billingMonth = null,
        ?int $billingYear = null
    ): array {
        $room = $meter->room;
        $previous = $previousOverride !== null ? round($previousOverride, 2) : $this->getLastApprovedReadingValue($meter);
        $current = round($currentReading, 2);

        if ($current < $previous) {
            throw new DomainException('Current meter reading (' . $current . ') cannot be less than previous reading (' . $previous . ').');
        }

        $units = round($current - $previous, 2);
        $rate = $rateOverride !== null
            ? round($rateOverride, 2)
            : ($room ? $this->resolveRate($room, $readingDate, $billingMonth, $billingYear) : round((float) ($meter->default_rate ?: 0), 2));
        $totalAmount = round($units * $rate, 2);
        $maintenance = max(0.0, round($maintenanceAmount, 2));
        $isHigh = $this->isHighConsumption($meter->id, $units);

        return [
            'meter_id' => $meter->id,
            'previous_reading' => $previous,
            'current_reading' => $current,
            'units_consumed' => $units,
            'rate_per_unit' => $rate,
            'total_amount' => $totalAmount,
            'maintenance_amount' => $maintenance,
            'grand_total' => round($totalAmount + $maintenance, 2),
            'is_high_consumption' => $isHigh,
        ];
    }

    /**
     * Record a meter reading inside a database transaction.
     */
    public function recordReading(ElectricityMeter $meter, array $data, int $userId): MeterReading
    {
        return DB::transaction(function () use ($meter, $data, $userId) {
            ElectricityMeter::where('id', $meter->id)->lockForUpdate()->firstOrFail();

            $room = $meter->room;
            if (!$room) {
                throw new DomainException('Meter is not assigned to a room.');
            }

            $readingType = $data['reading_type'] ?? 'regular';
            $readingDate = $data['reading_date'] ?? now()->toDateString();
            $parsedDate = Carbon::parse($readingDate);
            $billingMonth = (int) ($data['billing_month'] ?? $parsedDate->month);
            $billingYear = (int) ($data['billing_year'] ?? $parsedDate->year);

            $tenancyId = $data['tenancy_id'] ?? null;
            if ($tenancyId === null) {
                $activeTenancy = $room->activeTenancy()->first();
                $tenancyId = $activeTenancy ? $activeTenancy->id : null;
            }

            if ($readingType === 'regular') {
                $duplicateQuery = MeterReading::where('meter_id', $meter->id)
                    ->where('billing_year', $billingYear)
                    ->where('billing_month', $billingMonth)
                    ->where('reading_type', 'regular')
                    ->where('status', 'approved');

                if ($tenancyId !== null) {
                    $duplicateQuery->where('tenancy_id', $tenancyId);
                }

                if ($duplicateQuery->exists()) {
                    throw new DomainException('An approved regular meter reading already exists for this meter and billing period.');
                }
            }

            if ($readingType === 'correction') {
                if (empty($data['correction_of_id']) || empty($data['correction_reason'])) {
                    throw new DomainException('Correction readings require correction_of_id and correction_reason.');
                }

                $original = MeterReading::where('meter_id', $meter->id)
                    ->where('id', (int) $data['correction_of_id'])
                    ->firstOrFail();

                $original->update(['status' => 'superseded']);
                $previous = isset($data['previous_reading'])
                    ? round((float) $data['previous_reading'], 2)
                    : round((float) $original->previous_reading, 2);
            } else {
                $previous = isset($data['previous_reading'])
                    ? round((float) $data['previous_reading'], 2)
                    : $this->getLastApprovedReadingValue($meter);
            }

            $current = round((float) $data['current_reading'], 2);
            if ($readingType !== 'meter_reset' && $current < $previous) {
                throw new DomainException('Current reading (' . $current . ') cannot be less than previous reading (' . $previous . ').');
            }

            $units = $readingType === 'meter_reset' ? 0.0 : round($current - $previous, 2);
            $rate = isset($data['rate_per_unit'])
                ? round((float) $data['rate_per_unit'], 2)
                : $this->resolveRate($room, $readingDate, $billingMonth, $billingYear);
            $totalAmount = round($units * $rate, 2);
            $maintenanceAmount = isset($data['maintenance_amount']) ? max(0.0, round((float) $data['maintenance_amount'], 2)) : 0.0;
            $isHigh = $readingType === 'regular' ? $this->isHighConsumption($meter->id, $units) : false;

            $reading = MeterReading::create([
                'meter_id' => $meter->id,
                'room_id' => $room->id,
                'tenancy_id' => $tenancyId,
                'billing_month' => $billingMonth,
                'billing_year' => $billingYear,
                'reading_date' => $parsedDate->toDateString(),
                'reading_type' => $readingType,
                'previous_reading' => $previous,
                'current_reading' => $current,
                'units_consumed' => $units,
                'rate_per_unit' => $rate,
                'total_amount' => $totalAmount,
                'maintenance_amount' => $maintenanceAmount,
                'photo_path' => $data['photo_path'] ?? null,
                'status' => 'approved',
                'is_high_consumption' => $isHigh,
                'correction_of_id' => $data['correction_of_id'] ?? null,
                'correction_reason' => $data['correction_reason'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'recorded_by' => $userId,
            ]);

            $this->auditService->log(
                'meter_reading.' . $readingType,
                MeterReading::class,
                $reading->id,
                null,
                $reading->toArray(),
                $data['correction_reason'] ?? ($data['remarks'] ?? null),
                $room->property->owner_id
            );

            return $reading;
        });
    }

    /**
     * Edit an existing meter reading (including previous months) before payment is collected,
     * and automatically recalculate any linked unpaid monthly bill.
     */
    public function updateReading(MeterReading $reading, array $data, int $userId): array
    {
        return DB::transaction(function () use ($reading, $data, $userId) {
            $locked = MeterReading::where('id', $reading->id)->lockForUpdate()->firstOrFail();
            $meter = ElectricityMeter::where('id', $locked->meter_id)->lockForUpdate()->firstOrFail();
            $room = $meter->room;
            if (!$room) {
                throw new DomainException('Meter is not assigned to a room.');
            }

            $old = $locked->toArray();
            $oldMonth = (int) $locked->billing_month;
            $oldYear = (int) $locked->billing_year;
            $oldTenancyId = $locked->tenancy_id;

            $readingDate = $data['reading_date'] ?? ($locked->reading_date ? $locked->reading_date->toDateString() : now()->toDateString());
            $parsedDate = Carbon::parse($readingDate);
            $newMonth = isset($data['billing_month']) ? (int) $data['billing_month'] : $oldMonth;
            $newYear = isset($data['billing_year']) ? (int) $data['billing_year'] : $oldYear;
            $newTenancyId = array_key_exists('tenancy_id', $data) ? $data['tenancy_id'] : $oldTenancyId;

            if ($locked->reading_type === 'regular') {
                $duplicateQuery = MeterReading::where('meter_id', $meter->id)
                    ->where('id', '!=', $locked->id)
                    ->where('billing_year', $newYear)
                    ->where('billing_month', $newMonth)
                    ->where('reading_type', 'regular')
                    ->where('status', 'approved');

                if ($newTenancyId !== null) {
                    $duplicateQuery->where('tenancy_id', $newTenancyId);
                }

                if ($duplicateQuery->exists()) {
                    throw new DomainException('Another approved regular meter reading already exists for that billing period.');
                }
            }

            // Ensure no payment has been collected on any monthly bill linked to this reading or its old/new period
            $affectedBillIds = BillItem::where('meter_reading_id', $locked->id)->pluck('bill_id')->all();
            $periodBillsQuery = MonthlyBill::whereIn('id', $affectedBillIds ?: [0]);

            if ($oldTenancyId !== null) {
                $periodBillsQuery->orWhere(function ($q) use ($oldTenancyId, $oldMonth, $oldYear) {
                    $q->where('tenancy_id', $oldTenancyId)
                        ->where('billing_month', $oldMonth)
                        ->where('billing_year', $oldYear)
                        ->where('status', '!=', 'cancelled');
                });
            }
            if ($newTenancyId !== null && ($newMonth !== $oldMonth || $newYear !== $oldYear || $newTenancyId !== $oldTenancyId)) {
                $periodBillsQuery->orWhere(function ($q) use ($newTenancyId, $newMonth, $newYear) {
                    $q->where('tenancy_id', $newTenancyId)
                        ->where('billing_month', $newMonth)
                        ->where('billing_year', $newYear)
                        ->where('status', '!=', 'cancelled');
                });
            }

            $affectedBills = $periodBillsQuery->lockForUpdate()->get();
            foreach ($affectedBills as $bill) {
                $hasPayment = ((float) $bill->total_paid > 0.0)
                    || $bill->allocations()->whereHas('payment', function ($q) {
                        $q->where('is_reversed', false);
                    })->exists();
                if ($hasPayment) {
                    throw new DomainException(
                        'Cannot edit meter reading because payment has already been collected for bill ' . $bill->bill_number . '. Reverse the payment first.'
                    );
                }
            }

            $previous = array_key_exists('previous_reading', $data) && $data['previous_reading'] !== null
                ? round((float) $data['previous_reading'], 2)
                : round((float) $locked->previous_reading, 2);
            $current = array_key_exists('current_reading', $data) && $data['current_reading'] !== null
                ? round((float) $data['current_reading'], 2)
                : round((float) $locked->current_reading, 2);

            if ($locked->reading_type !== 'meter_reset' && $current < $previous) {
                throw new DomainException('Current reading (' . $current . ') cannot be less than previous reading (' . $previous . ').');
            }

            $units = $locked->reading_type === 'meter_reset' ? 0.0 : round($current - $previous, 2);
            $rate = array_key_exists('rate_per_unit', $data) && $data['rate_per_unit'] !== null
                ? round((float) $data['rate_per_unit'], 2)
                : round((float) $locked->rate_per_unit, 2);
            $totalAmount = round($units * $rate, 2);
            $maintenanceAmount = array_key_exists('maintenance_amount', $data) && $data['maintenance_amount'] !== null
                ? max(0.0, round((float) $data['maintenance_amount'], 2))
                : round((float) $locked->maintenance_amount, 2);
            $isHigh = $locked->reading_type === 'regular' ? $this->isHighConsumption($meter->id, $units) : false;

            $locked->update([
                'tenancy_id' => $newTenancyId,
                'billing_month' => $newMonth,
                'billing_year' => $newYear,
                'reading_date' => $parsedDate->toDateString(),
                'previous_reading' => $previous,
                'current_reading' => $current,
                'units_consumed' => $units,
                'rate_per_unit' => $rate,
                'total_amount' => $totalAmount,
                'maintenance_amount' => $maintenanceAmount,
                'is_high_consumption' => $isHigh,
                'remarks' => array_key_exists('remarks', $data) ? $data['remarks'] : $locked->remarks,
            ]);

            $syncedBills = [];
            foreach ($affectedBills as $bill) {
                if ($bill->status === 'cancelled') {
                    continue;
                }
                $tenancy = Tenancy::find($bill->tenancy_id);
                if ($tenancy) {
                    $syncedBills[] = $this->syncUnpaidBillElectricity($bill, $tenancy, (int) $bill->billing_month, (int) $bill->billing_year);
                }
            }

            $fresh = $locked->fresh(['meter', 'room', 'tenancy.tenant']);
            $this->auditService->log('meter_reading.updated', MeterReading::class, $fresh->id, $old, $fresh->toArray(), $data['remarks'] ?? null, $room->property->owner_id);

            return [
                'reading' => $fresh,
                'synced_bill' => !empty($syncedBills) ? $syncedBills[count($syncedBills) - 1] : null,
            ];
        });
    }

    /**
     * Recompute an unpaid monthly bill's electricity & maintenance lines from current meter readings.
     */
    protected function syncUnpaidBillElectricity(MonthlyBill $bill, Tenancy $tenancy, int $month, int $year): MonthlyBill
    {
        $elecInfo = $this->getTenancyMonthConsumption($tenancy, $month, $year);

        // Remove existing electricity and auto-generated maintenance bill items; keep rent, credits, debits, custom charges
        $bill->items()
            ->where(function ($q) {
                $q->where('item_type', 'electricity')
                    ->orWhere(function ($q2) {
                        $q2->where('item_type', 'other_charge')
                            ->where('description', 'Maintenance Amount');
                    });
            })
            ->delete();

        if ($elecInfo['total_amount'] > 0) {
            BillItem::create([
                'bill_id' => $bill->id,
                'item_type' => 'electricity',
                'description' => 'Electricity Charges (' . $elecInfo['units_consumed'] . ' units @ ' . $elecInfo['rate_per_unit'] . ')',
                'quantity' => $elecInfo['units_consumed'],
                'unit_rate' => $elecInfo['rate_per_unit'],
                'amount' => $elecInfo['total_amount'],
                'paid_amount' => 0,
                'meter_reading_id' => !empty($elecInfo['reading_ids']) ? $elecInfo['reading_ids'][0] : null,
            ]);
        }

        if ($elecInfo['maintenance_amount'] > 0) {
            BillItem::create([
                'bill_id' => $bill->id,
                'item_type' => 'other_charge',
                'description' => 'Maintenance Amount',
                'quantity' => 1,
                'unit_rate' => $elecInfo['maintenance_amount'],
                'amount' => $elecInfo['maintenance_amount'],
                'paid_amount' => 0,
            ]);
        }

        $otherCharges = round((float) $bill->items()->whereIn('item_type', ['other_charge', 'debit'])->sum('amount'), 2);
        $ownGross = round((float) $bill->rent_amount + $elecInfo['total_amount'] + $otherCharges, 2);
        $ownNet = max(0.0, round($ownGross - (float) $bill->advance_adjusted - (float) $bill->credits_amount, 2));
        $totalPayable = max(0.0, round($ownNet + (float) $bill->previous_outstanding, 2));
        $remaining = max(0.0, round($ownNet - (float) $bill->total_paid, 2));

        $status = $bill->status;
        if ($bill->status !== 'draft') {
            $status = $remaining <= 0.0 ? 'paid' : ((float) $bill->advance_adjusted > 0.0 ? 'partially_paid' : 'finalized');
        }

        $bill->update([
            'electricity_previous_reading' => $elecInfo['previous_reading'],
            'electricity_current_reading' => $elecInfo['current_reading'],
            'electricity_units' => $elecInfo['units_consumed'],
            'electricity_rate' => $elecInfo['rate_per_unit'],
            'electricity_amount' => $elecInfo['total_amount'],
            'other_charges' => $otherCharges,
            'total_payable' => $totalPayable,
            'remaining_balance' => $remaining,
            'status' => $status,
        ]);

        return $bill->fresh(['items', 'room', 'tenant']);
    }

    /**
     * Record meter replacement or reset event.
     */
    public function recordMeterEvent(ElectricityMeter $meter, array $data, int $userId): array
    {
        return DB::transaction(function () use ($meter, $data, $userId) {
            $eventType = $data['event_type'];
            $eventDate = $data['event_date'] ?? now()->toDateString();

            $event = MeterEvent::create([
                'meter_id' => $meter->id,
                'room_id' => $meter->room_id,
                'event_type' => $eventType,
                'event_date' => $eventDate,
                'old_meter_number' => $meter->meter_number,
                'new_meter_number' => $data['new_meter_number'] ?? null,
                'final_old_reading' => $data['final_old_reading'] ?? null,
                'initial_new_reading' => $data['initial_new_reading'] ?? null,
                'reason' => $data['reason'] ?? null,
                'recorded_by' => $userId,
            ]);

            $newMeter = null;

            if ($eventType === 'replaced') {
                if (empty($data['new_meter_number'])) {
                    throw new DomainException('New meter number is required when replacing a meter.');
                }

                if (isset($data['final_old_reading'])) {
                    $this->recordReading($meter, [
                        'reading_date' => $eventDate,
                        'reading_type' => 'closing',
                        'current_reading' => (float) $data['final_old_reading'],
                        'remarks' => 'Final reading before meter replacement: ' . ($data['reason'] ?? ''),
                    ], $userId);
                }

                $meter->update(['status' => 'replaced']);

                $newMeter = ElectricityMeter::create([
                    'property_id' => $meter->property_id,
                    'room_id' => $meter->room_id,
                    'meter_number' => $data['new_meter_number'],
                    'meter_type' => $data['meter_type'] ?? $meter->meter_type,
                    'installation_date' => $eventDate,
                    'initial_reading' => (float) ($data['initial_new_reading'] ?? 0),
                    'status' => 'active',
                    'default_rate' => $meter->default_rate,
                    'notes' => 'Replaced meter ' . $meter->meter_number,
                ]);
            } elseif ($eventType === 'reset') {
                $resetReading = (float) ($data['initial_new_reading'] ?? 0);
                $this->recordReading($meter, [
                    'reading_date' => $eventDate,
                    'reading_type' => 'meter_reset',
                    'previous_reading' => $this->getLastApprovedReadingValue($meter),
                    'current_reading' => $resetReading,
                    'remarks' => 'Meter reset event: ' . ($data['reason'] ?? ''),
                ], $userId);
            }

            $ownerId = $meter->property ? $meter->property->owner_id : $userId;
            $this->auditService->log('meter.event.' . $eventType, MeterEvent::class, $event->id, null, $event->toArray(), $data['reason'] ?? null, $ownerId);

            return [
                'event' => $event,
                'new_meter' => $newMeter,
            ];
        });
    }

    /**
     * Get electricity summary for a tenancy within a billing month/year.
     */
    public function getTenancyMonthConsumption(Tenancy $tenancy, int $month, int $year): array
    {
        $readings = MeterReading::where('tenancy_id', $tenancy->id)
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->where('status', 'approved')
            ->whereIn('reading_type', ['regular', 'closing', 'correction'])
            ->orderBy('reading_date')
            ->orderBy('id')
            ->get();

        if ($readings->isEmpty()) {
            return [
                'has_reading' => false,
                'previous_reading' => null,
                'current_reading' => null,
                'units_consumed' => 0.0,
                'rate_per_unit' => $this->resolveRate($tenancy->room, Carbon::create($year, $month, 1)->endOfMonth()->toDateString(), $month, $year),
                'total_amount' => 0.0,
                'maintenance_amount' => 0.0,
                'reading_ids' => [],
            ];
        }

        $first = $readings->first();
        $last = $readings->last();
        $units = round((float) $readings->sum('units_consumed'), 2);
        $amount = round((float) $readings->sum('total_amount'), 2);
        $maintenance = round((float) $readings->sum('maintenance_amount'), 2);
        $rate = round((float) $last->rate_per_unit, 2);

        return [
            'has_reading' => true,
            'previous_reading' => round((float) $first->previous_reading, 2),
            'current_reading' => round((float) $last->current_reading, 2),
            'units_consumed' => $units,
            'rate_per_unit' => $rate,
            'total_amount' => $amount,
            'maintenance_amount' => $maintenance,
            'reading_ids' => $readings->pluck('id')->all(),
        ];
    }

    protected function isHighConsumption(int $meterId, float $units): bool
    {
        if ($units <= 0) {
            return false;
        }

        $recent = MeterReading::where('meter_id', $meterId)
            ->where('reading_type', 'regular')
            ->where('status', 'approved')
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->limit(3)
            ->pluck('units_consumed');

        if ($recent->count() === 0) {
            return $units > (float) config('rental.high_consumption_fallback_units', 500);
        }

        $avg = (float) $recent->avg();
        if ($avg <= 0) {
            return $units > (float) config('rental.high_consumption_fallback_units', 500);
        }

        return $units > ($avg * (float) config('rental.high_consumption_multiplier', 2.5));
    }
}
