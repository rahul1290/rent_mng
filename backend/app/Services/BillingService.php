<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\BillAdjustment;
use App\Models\BillItem;
use App\Models\MonthlyBill;
use App\Models\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BillingService
{
    /**
     * @var ElectricityService
     */
    protected $electricityService;

    /**
     * @var AdvanceService
     */
    protected $advanceService;

    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(
        ElectricityService $electricityService,
        AdvanceService $advanceService,
        AuditService $auditService
    ) {
        $this->electricityService = $electricityService;
        $this->advanceService = $advanceService;
        $this->auditService = $auditService;
    }

    /**
     * Compute prorated or full rent for a tenancy in a given month/year.
     */
    public function calculateRentForMonth(Tenancy $tenancy, int $month, int $year): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();

        $moveIn = Carbon::parse($tenancy->move_in_date)->startOfDay();
        $moveOut = $tenancy->move_out_date ? Carbon::parse($tenancy->move_out_date)->startOfDay() : null;

        $periodStart = $moveIn->gt($monthStart) ? $moveIn : $monthStart;
        $periodEnd = ($moveOut && $moveOut->lt($monthEnd)) ? $moveOut : $monthEnd;

        if ($periodStart->gt($periodEnd)) {
            throw new DomainException('Tenancy was not active during ' . $monthStart->format('F Y') . '.');
        }

        $baseRent = (float) $tenancy->monthly_rent;
        $daysInMonth = (int) $monthStart->daysInMonth;
        $occupiedDays = (int) $periodStart->diffInDays($periodEnd) + 1;

        if ($tenancy->proration_enabled && $occupiedDays < $daysInMonth) {
            $rentAmount = round(($baseRent * $occupiedDays) / $daysInMonth, 2);
        } else {
            $rentAmount = round($baseRent, 2);
        }

        return [
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'days_in_month' => $daysInMonth,
            'occupied_days' => $occupiedDays,
            'rent_amount' => $rentAmount,
        ];
    }

    /**
     * Calculate unpaid balance from prior months for the same tenancy.
     */
    public function getPreviousOutstanding(Tenancy $tenancy, int $month, int $year): float
    {
        $sum = MonthlyBill::where('tenancy_id', $tenancy->id)
            ->whereIn('status', ['finalized', 'partially_paid'])
            ->where(function ($q) use ($month, $year) {
                $q->where('billing_year', '<', $year)
                    ->orWhere(function ($q2) use ($month, $year) {
                        $q2->where('billing_year', $year)
                            ->where('billing_month', '<', $month);
                    });
            })
            ->sum('remaining_balance');

        return round((float) $sum, 2);
    }

    /**
     * Preview bills for eligible tenancies in a month/year.
     */
    public function previewBills(int $ownerId, int $month, int $year, ?int $propertyId = null, array $roomIds = [], bool $autoApplyAdvance = true): array
    {
        $tenancies = $this->getEligibleTenancies($ownerId, $month, $year, $propertyId, $roomIds);
        $previews = [];

        foreach ($tenancies as $tenancy) {
            $alreadyExists = MonthlyBill::where('tenancy_id', $tenancy->id)
                ->where('billing_year', $year)
                ->where('billing_month', $month)
                ->where('status', '!=', 'cancelled')
                ->exists();

            $rentInfo = $this->calculateRentForMonth($tenancy, $month, $year);
            $elecInfo = $this->electricityService->getTenancyMonthConsumption($tenancy, $month, $year);
            $prevOutstanding = $this->getPreviousOutstanding($tenancy, $month, $year);
            $availableAdvance = $this->advanceService->getBalance($tenancy->tenant_id);

            $gross = round($rentInfo['rent_amount'] + $elecInfo['total_amount'] + $elecInfo['maintenance_amount'] + $prevOutstanding, 2);
            $suggestedAdvance = $autoApplyAdvance ? round(min($availableAdvance, $gross), 2) : 0.0;
            $totalPayable = max(0.0, round($gross - $suggestedAdvance, 2));

            $previews[] = [
                'tenancy_id' => $tenancy->id,
                'property_id' => $tenancy->property_id,
                'room_id' => $tenancy->room_id,
                'room_number' => $tenancy->room->room_number,
                'tenant_id' => $tenancy->tenant_id,
                'tenant_name' => $tenancy->tenant->full_name,
                'billing_month' => $month,
                'billing_year' => $year,
                'period_start' => $rentInfo['period_start'],
                'period_end' => $rentInfo['period_end'],
                'rent_amount' => $rentInfo['rent_amount'],
                'electricity_has_reading' => $elecInfo['has_reading'],
                'electricity_previous_reading' => $elecInfo['previous_reading'],
                'electricity_current_reading' => $elecInfo['current_reading'],
                'electricity_units' => $elecInfo['units_consumed'],
                'electricity_rate' => $elecInfo['rate_per_unit'],
                'electricity_amount' => $elecInfo['total_amount'],
                'maintenance_amount' => $elecInfo['maintenance_amount'],
                'previous_outstanding' => $prevOutstanding,
                'available_advance' => $availableAdvance,
                'advance_adjusted' => $suggestedAdvance,
                'total_payable' => $totalPayable,
                'already_billed' => $alreadyExists,
            ];
        }

        return $previews;
    }

    /**
     * Generate bills for all or selected rooms/tenancies.
     */
    public function generateBills(
        int $ownerId,
        int $month,
        int $year,
        ?int $propertyId = null,
        array $roomIds = [],
        bool $finalize = true,
        bool $autoApplyAdvance = true,
        array $otherChargesByRoom = [],
        ?string $notes = null
    ): array {
        $tenancies = $this->getEligibleTenancies($ownerId, $month, $year, $propertyId, $roomIds);

        if ($tenancies->isEmpty()) {
            throw new DomainException('No active or eligible tenancies found for the selected rooms and period.');
        }

        return DB::transaction(function () use (
            $tenancies,
            $ownerId,
            $month,
            $year,
            $finalize,
            $autoApplyAdvance,
            $otherChargesByRoom,
            $notes
        ) {
            $createdBills = [];
            $skippedMessages = [];

            foreach ($tenancies as $tenancy) {
                $existing = MonthlyBill::where('tenancy_id', $tenancy->id)
                    ->where('billing_year', $year)
                    ->where('billing_month', $month)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existing) {
                    $skippedMessages[] = 'Bill already exists for Room ' . $tenancy->room->room_number . ' (' . $tenancy->tenant->full_name . ') for ' . $month . '/' . $year . '.';
                    continue;
                }

                $rentInfo = $this->calculateRentForMonth($tenancy, $month, $year);
                $elecInfo = $this->electricityService->getTenancyMonthConsumption($tenancy, $month, $year);
                $prevOutstanding = $this->getPreviousOutstanding($tenancy, $month, $year);
                $maintenanceCharges = round((float) ($elecInfo['maintenance_amount'] ?? 0.0), 2);
                $manualOtherCharges = round((float) ($otherChargesByRoom[$tenancy->room_id] ?? 0.0), 2);
                $otherCharges = round($maintenanceCharges + $manualOtherCharges, 2);

                $ownCharges = round($rentInfo['rent_amount'] + $elecInfo['total_amount'] + $otherCharges, 2);
                $totalPayable = round($ownCharges + $prevOutstanding, 2);

                $billNumber = sprintf('BILL-%04d%02d-R%d-T%d', $year, $month, $tenancy->room_id, $tenancy->id);

                $bill = MonthlyBill::create([
                    'owner_id' => $ownerId,
                    'property_id' => $tenancy->property_id,
                    'room_id' => $tenancy->room_id,
                    'tenant_id' => $tenancy->tenant_id,
                    'tenancy_id' => $tenancy->id,
                    'bill_number' => $billNumber,
                    'billing_month' => $month,
                    'billing_year' => $year,
                    'period_start' => $rentInfo['period_start'],
                    'period_end' => $rentInfo['period_end'],
                    'rent_amount' => $rentInfo['rent_amount'],
                    'electricity_previous_reading' => $elecInfo['previous_reading'],
                    'electricity_current_reading' => $elecInfo['current_reading'],
                    'electricity_units' => $elecInfo['units_consumed'],
                    'electricity_rate' => $elecInfo['rate_per_unit'],
                    'electricity_amount' => $elecInfo['total_amount'],
                    'other_charges' => $otherCharges,
                    'previous_outstanding' => $prevOutstanding,
                    'advance_adjusted' => 0,
                    'credits_amount' => 0,
                    'total_payable' => $totalPayable,
                    'rent_paid' => 0,
                    'electricity_paid' => 0,
                    'other_paid' => 0,
                    'total_paid' => 0,
                    'remaining_balance' => $ownCharges,
                    'status' => 'draft',
                    'generated_at' => now(),
                    'notes' => $notes,
                ]);

                if ($rentInfo['rent_amount'] > 0) {
                    BillItem::create([
                        'bill_id' => $bill->id,
                        'item_type' => 'rent',
                        'description' => 'Monthly Rent (' . Carbon::create($year, $month, 1)->format('F Y') . ')',
                        'quantity' => 1,
                        'unit_rate' => $rentInfo['rent_amount'],
                        'amount' => $rentInfo['rent_amount'],
                        'paid_amount' => 0,
                    ]);
                }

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

                if ($maintenanceCharges > 0) {
                    BillItem::create([
                        'bill_id' => $bill->id,
                        'item_type' => 'other_charge',
                        'description' => 'Maintenance Amount',
                        'quantity' => 1,
                        'unit_rate' => $maintenanceCharges,
                        'amount' => $maintenanceCharges,
                        'paid_amount' => 0,
                    ]);
                }

                if ($manualOtherCharges > 0) {
                    BillItem::create([
                        'bill_id' => $bill->id,
                        'item_type' => 'other_charge',
                        'description' => 'Other Charges',
                        'quantity' => 1,
                        'unit_rate' => $manualOtherCharges,
                        'amount' => $manualOtherCharges,
                        'paid_amount' => 0,
                    ]);
                }

                if ($finalize) {
                    $bill = $this->finalizeBill($bill, $ownerId, $autoApplyAdvance);
                }

                $createdBills[] = $bill->fresh(['items', 'room', 'tenant', 'tenancy']);
            }

            if (empty($createdBills)) {
                $msg = count($skippedMessages) === 1
                    ? $skippedMessages[0]
                    : 'Bills already exist for all eligible room(s) for ' . $month . '/' . $year . '.';
                throw new DomainException($msg);
            }

            return $createdBills;
        });
    }

    /**
     * Edit a draft or finalized unpaid bill (blocked once cash payment has been collected).
     */
    public function updateDraftBill(MonthlyBill $bill, array $data, int $userId): MonthlyBill
    {
        if ($bill->status === 'cancelled') {
            throw new DomainException('Cancelled bills cannot be edited.');
        }

        if ((float) $bill->total_paid > 0.0) {
            throw new DomainException('Cannot directly edit bill after payment is collected. Use credit/debit adjustments or reverse the payment first.');
        }

        return DB::transaction(function () use ($bill, $data, $userId) {
            $locked = MonthlyBill::where('id', $bill->id)->lockForUpdate()->firstOrFail();
            $old = $locked->toArray();

            $rent = isset($data['rent_amount']) ? round((float) $data['rent_amount'], 2) : (float) $locked->rent_amount;
            $electricity = isset($data['electricity_amount']) ? round((float) $data['electricity_amount'], 2) : (float) $locked->electricity_amount;
            $other = isset($data['other_charges']) ? round((float) $data['other_charges'], 2) : (float) $locked->other_charges;
            $prevOut = isset($data['previous_outstanding']) ? round((float) $data['previous_outstanding'], 2) : (float) $locked->previous_outstanding;

            $ownGross = round($rent + $electricity + $other, 2);
            $ownNet = max(0.0, round($ownGross - (float) $locked->advance_adjusted - (float) $locked->credits_amount, 2));
            $totalPayable = max(0.0, round($ownNet + $prevOut, 2));

            $status = $locked->status === 'draft'
                ? 'draft'
                : ($ownNet <= 0.0 ? 'paid' : ((float) $locked->advance_adjusted > 0.0 ? 'partially_paid' : 'finalized'));

            $locked->update([
                'rent_amount' => $rent,
                'electricity_amount' => $electricity,
                'other_charges' => $other,
                'previous_outstanding' => $prevOut,
                'electricity_units' => isset($data['electricity_units']) ? round((float) $data['electricity_units'], 2) : $locked->electricity_units,
                'electricity_rate' => isset($data['electricity_rate']) ? round((float) $data['electricity_rate'], 2) : $locked->electricity_rate,
                'total_payable' => $totalPayable,
                'remaining_balance' => $ownNet,
                'status' => $status,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $locked->notes,
            ]);

            $locked->items()->whereIn('item_type', ['rent', 'electricity', 'other_charge'])->delete();
            if ($rent > 0) {
                BillItem::create([
                    'bill_id' => $locked->id,
                    'item_type' => 'rent',
                    'description' => 'Monthly Rent',
                    'quantity' => 1,
                    'unit_rate' => $rent,
                    'amount' => $rent,
                    'paid_amount' => 0,
                ]);
            }
            if ($electricity > 0) {
                BillItem::create([
                    'bill_id' => $locked->id,
                    'item_type' => 'electricity',
                    'description' => 'Electricity Charges',
                    'quantity' => $locked->electricity_units ?: 1,
                    'unit_rate' => $locked->electricity_rate ?: $electricity,
                    'amount' => $electricity,
                    'paid_amount' => 0,
                ]);
            }
            if ($other > 0) {
                BillItem::create([
                    'bill_id' => $locked->id,
                    'item_type' => 'other_charge',
                    'description' => 'Maintenance / Other Charges',
                    'quantity' => 1,
                    'unit_rate' => $other,
                    'amount' => $other,
                    'paid_amount' => 0,
                ]);
            }

            $this->auditService->log('bill.updated', MonthlyBill::class, $locked->id, $old, $locked->fresh()->toArray(), null, $userId);

            return $locked->fresh(['items', 'room', 'tenant']);
        });
    }

    /**
     * Finalize a draft bill and optionally apply available advance balance.
     */
    public function finalizeBill(MonthlyBill $bill, int $userId, bool $autoApplyAdvance = true): MonthlyBill
    {
        return DB::transaction(function () use ($bill, $userId, $autoApplyAdvance) {
            $locked = MonthlyBill::where('id', $bill->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft') {
                throw new DomainException('Only draft bills can be finalized.');
            }

            $locked->update([
                'status' => ((float) $locked->remaining_balance <= 0.0) ? 'paid' : 'finalized',
                'finalized_at' => now(),
            ]);

            if ($autoApplyAdvance && (float) $locked->remaining_balance > 0) {
                $availableAdvance = $this->advanceService->getBalance($locked->tenant_id);
                if ($availableAdvance > 0) {
                    $apply = round(min($availableAdvance, (float) $locked->remaining_balance), 2);
                    if ($apply > 0) {
                        $this->advanceService->adjustAgainstBill(
                            $locked->tenant,
                            $locked,
                            $apply,
                            now()->toDateString(),
                            $userId,
                            'Automatic advance adjustment on bill finalization'
                        );
                    }
                }
            }

            $fresh = $locked->fresh(['items', 'room', 'tenant', 'tenancy']);
            $this->auditService->log('bill.finalized', MonthlyBill::class, $fresh->id, null, $fresh->toArray(), null, $locked->owner_id);

            return $fresh;
        });
    }

    /**
     * Add an auditable credit/debit/waiver adjustment to a finalized bill.
     */
    public function addAdjustment(MonthlyBill $bill, array $data, int $userId): BillAdjustment
    {
        if (!in_array($bill->status, ['finalized', 'partially_paid', 'paid'], true)) {
            throw new DomainException('Adjustments can only be added to finalized bills.');
        }

        return DB::transaction(function () use ($bill, $data, $userId) {
            $locked = MonthlyBill::where('id', $bill->id)->lockForUpdate()->firstOrFail();
            $amount = round((float) $data['amount'], 2);
            $type = $data['adjustment_type'];
            $component = $data['component'];

            $adjustment = BillAdjustment::create([
                'monthly_bill_id' => $locked->id,
                'adjustment_type' => $type,
                'component' => $component,
                'amount' => $amount,
                'reason' => $data['reason'],
                'created_by' => $userId,
            ]);

            $isCredit = in_array($type, ['credit', 'waiver'], true);
            $itemType = $isCredit ? 'credit' : 'debit';

            BillItem::create([
                'bill_id' => $locked->id,
                'item_type' => $itemType,
                'description' => ucfirst($type) . ' (' . $component . '): ' . $data['reason'],
                'quantity' => 1,
                'unit_rate' => $amount,
                'amount' => $amount,
                'paid_amount' => 0,
            ]);

            $credits = (float) $locked->credits_amount;
            $otherCharges = (float) $locked->other_charges;
            if ($isCredit) {
                $credits = round($credits + $amount, 2);
            } else {
                $otherCharges = round($otherCharges + $amount, 2);
            }

            $ownNet = max(0.0, round(
                (float) $locked->rent_amount
                + (float) $locked->electricity_amount
                + $otherCharges
                - (float) $locked->advance_adjusted
                - $credits,
                2
            ));

            $totalPayable = max(0.0, round($ownNet + (float) $locked->previous_outstanding, 2));
            $remaining = max(0.0, round($ownNet - (float) $locked->total_paid, 2));
            $status = $remaining <= 0.0 ? 'paid' : (((float) $locked->total_paid > 0 || (float) $locked->advance_adjusted > 0) ? 'partially_paid' : 'finalized');

            $locked->update([
                'other_charges' => $otherCharges,
                'credits_amount' => $credits,
                'total_payable' => $totalPayable,
                'remaining_balance' => $remaining,
                'status' => $status,
            ]);

            $this->auditService->log('bill.adjusted', MonthlyBill::class, $locked->id, null, $adjustment->toArray(), $data['reason'], $locked->owner_id);

            return $adjustment;
        });
    }

    protected function getEligibleTenancies(int $ownerId, int $month, int $year, ?int $propertyId = null, array $roomIds = [])
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay()->toDateString();
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $query = Tenancy::where('owner_id', $ownerId)
            ->where('status', '!=', 'cancelled')
            ->where('move_in_date', '<=', $monthEnd)
            ->where(function ($q) use ($monthStart) {
                $q->whereNull('move_out_date')
                    ->orWhere('move_out_date', '>=', $monthStart);
            })
            ->with(['room', 'tenant', 'property']);

        if ($propertyId !== null) {
            $query->where('property_id', $propertyId);
        }

        if (!empty($roomIds)) {
            $query->whereIn('room_id', $roomIds);
        }

        return $query->orderBy('room_id')->get();
    }
}
