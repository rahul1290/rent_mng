<?php

namespace App\Services;

use App\Models\AdvanceTransaction;
use App\Models\MeterReading;
use App\Models\MonthlyBill;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Room;
use App\Models\Tenancy;
use Carbon\Carbon;

class DashboardService
{
    /**
     * Build complete historical or current month dashboard metrics for an owner.
     */
    public function getSummary(int $ownerId, int $month, int $year, ?int $propertyId = null): array
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfDay()->toDateString();
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $propertiesQuery = Property::where('owner_id', $ownerId)->where('is_active', true);
        if ($propertyId !== null) {
            $propertiesQuery->where('id', $propertyId);
        }
        $totalProperties = Property::where('owner_id', $ownerId)->where('is_active', true)->count();

        $rooms = Room::whereHas('property', function ($q) use ($ownerId, $propertyId) {
            $q->where('owner_id', $ownerId);
            if ($propertyId !== null) {
                $q->where('id', $propertyId);
            }
        })
            ->where('is_archived', false)
            ->with(['property:id,name', 'activeMeter:id,room_id,meter_number'])
            ->orderBy('property_id')
            ->orderBy('room_number')
            ->get();

        $tenanciesInMonth = Tenancy::where('owner_id', $ownerId)
            ->when($propertyId !== null, function ($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            })
            ->where('status', '!=', 'cancelled')
            ->where('move_in_date', '<=', $periodEnd)
            ->where(function ($q) use ($periodStart) {
                $q->whereNull('move_out_date')
                    ->orWhere('move_out_date', '>=', $periodStart);
            })
            ->with('tenant:id,full_name,mobile')
            ->orderByDesc('move_in_date')
            ->get()
            ->groupBy('room_id');

        $bills = MonthlyBill::where('owner_id', $ownerId)
            ->when($propertyId !== null, function ($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            })
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->where('status', '!=', 'cancelled')
            ->with('tenant:id,full_name,mobile')
            ->get();

        $billsByRoom = $bills->groupBy('room_id');

        $readings = MeterReading::whereHas('room.property', function ($q) use ($ownerId, $propertyId) {
            $q->where('owner_id', $ownerId);
            if ($propertyId !== null) {
                $q->where('id', $propertyId);
            }
        })
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->where('status', 'approved')
            ->whereIn('reading_type', ['regular', 'closing', 'correction'])
            ->get();

        $readingsByRoom = $readings->groupBy('room_id');

        $totalRooms = $rooms->count();
        $occupiedRooms = 0;
        $vacantRooms = 0;
        $activeTenantIds = [];
        $roomsMissingReadings = [];
        $roomWiseStatus = [];

        $totalExpectedRent = 0.0;
        $totalRentCollected = 0.0;
        $partiallyPaidRent = 0.0;
        $totalElectricityCharges = 0.0;
        $electricityCollected = 0.0;

        foreach ($rooms as $room) {
            $roomTenancies = $tenanciesInMonth->get($room->id, collect());
            $primaryTenancy = $roomTenancies->first();
            $roomBills = $billsByRoom->get($room->id, collect());
            $primaryBill = $roomBills->first();
            $roomReadings = $readingsByRoom->get($room->id, collect());

            if ($primaryTenancy) {
                $occupiedRooms++;
                $activeTenantIds[$primaryTenancy->tenant_id] = true;

                if ($room->activeMeter && $roomReadings->isEmpty()) {
                    $roomsMissingReadings[] = [
                        'room_id' => $room->id,
                        'room_number' => $room->room_number,
                        'tenant_name' => $primaryTenancy->tenant ? $primaryTenancy->tenant->full_name : null,
                        'meter_id' => $room->activeMeter->id,
                        'meter_number' => $room->activeMeter->meter_number,
                    ];
                }
            } elseif ($room->status !== 'maintenance') {
                $vacantRooms++;
            }

            if ($roomBills->isNotEmpty()) {
                foreach ($roomBills as $bill) {
                    $rentAmt = (float) $bill->rent_amount;
                    $elecAmt = (float) $bill->electricity_amount;
                    $rentPaid = (float) $bill->rent_paid;
                    $elecPaid = (float) $bill->electricity_paid;

                    $totalExpectedRent += $rentAmt;
                    $totalRentCollected += $rentPaid;
                    if ($rentPaid > 0 && $rentPaid < $rentAmt) {
                        $partiallyPaidRent += $rentPaid;
                    }

                    $totalElectricityCharges += $elecAmt;
                    $electricityCollected += $elecPaid;
                }

                $billRent = (float) $roomBills->sum('rent_amount');
                $billRentPaid = (float) $roomBills->sum('rent_paid');
                $billElec = (float) $roomBills->sum('electricity_amount');
                $billElecPaid = (float) $roomBills->sum('electricity_paid');
                $billAdv = (float) $roomBills->sum('advance_adjusted');
                $billCredits = (float) $roomBills->sum('credits_amount');
                $billRem = (float) $roomBills->sum('remaining_balance');

                $rentStatus = $this->resolveComponentStatus($billRent, $billRentPaid, $billRem, $billAdv + $billCredits, $primaryBill->status);
                $elecStatus = $this->resolveComponentStatus($billElec, $billElecPaid, $billRem, $billAdv + $billCredits, $primaryBill->status);

                $roomWiseStatus[] = [
                    'room_id' => $room->id,
                    'room_number' => $room->room_number,
                    'floor_number' => $room->floor_number,
                    'property_name' => $room->property ? $room->property->name : null,
                    'tenant_id' => $primaryBill->tenant_id,
                    'tenant_name' => $primaryBill->tenant ? $primaryBill->tenant->full_name : null,
                    'tenancy_id' => $primaryBill->tenancy_id,
                    'bill_id' => $primaryBill->id,
                    'bill_status' => $primaryBill->status,
                    'rent' => round($billRent, 2),
                    'electricity' => round($billElec, 2),
                    'rent_paid' => round($billRentPaid, 2),
                    'electricity_paid' => round($billElecPaid, 2),
                    'remaining_balance' => round($billRem, 2),
                    'rent_status' => $rentStatus,
                    'electricity_status' => $elecStatus,
                ];
            } elseif ($primaryTenancy) {
                $expectedRent = (float) $primaryTenancy->monthly_rent;
                $readingCharge = (float) $roomReadings->sum('total_amount');

                $totalExpectedRent += $expectedRent;
                $totalElectricityCharges += $readingCharge;

                $roomWiseStatus[] = [
                    'room_id' => $room->id,
                    'room_number' => $room->room_number,
                    'floor_number' => $room->floor_number,
                    'property_name' => $room->property ? $room->property->name : null,
                    'tenant_id' => $primaryTenancy->tenant_id,
                    'tenant_name' => $primaryTenancy->tenant ? $primaryTenancy->tenant->full_name : null,
                    'tenancy_id' => $primaryTenancy->id,
                    'bill_id' => null,
                    'bill_status' => 'not_generated',
                    'rent' => round($expectedRent, 2),
                    'electricity' => round($readingCharge, 2),
                    'rent_paid' => 0.0,
                    'electricity_paid' => 0.0,
                    'remaining_balance' => round($expectedRent + $readingCharge, 2),
                    'rent_status' => 'not_generated',
                    'electricity_status' => 'not_generated',
                ];
            } else {
                $roomWiseStatus[] = [
                    'room_id' => $room->id,
                    'room_number' => $room->room_number,
                    'floor_number' => $room->floor_number,
                    'property_name' => $room->property ? $room->property->name : null,
                    'tenant_id' => null,
                    'tenant_name' => null,
                    'tenancy_id' => null,
                    'bill_id' => null,
                    'bill_status' => 'vacant',
                    'rent' => 0.0,
                    'electricity' => 0.0,
                    'rent_paid' => 0.0,
                    'electricity_paid' => 0.0,
                    'remaining_balance' => 0.0,
                    'rent_status' => 'vacant',
                    'electricity_status' => 'vacant',
                ];
            }
        }

        $totalUnitsConsumed = round((float) $readings->sum('units_consumed'), 2);
        $totalRentPending = max(0.0, round($totalExpectedRent - $totalRentCollected, 2));
        $electricityPending = max(0.0, round($totalElectricityCharges - $electricityCollected, 2));

        $totalMonthlyCollection = (float) Payment::where('owner_id', $ownerId)
            ->when($propertyId !== null, function ($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            })
            ->where('is_reversed', false)
            ->whereBetween('payment_date', [$periodStart, $periodEnd])
            ->sum('amount');

        $totalOutstandingAmount = (float) MonthlyBill::where('owner_id', $ownerId)
            ->when($propertyId !== null, function ($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            })
            ->whereIn('status', ['finalized', 'partially_paid'])
            ->where(function ($q) use ($month, $year) {
                $q->where('billing_year', '<', $year)
                    ->orWhere(function ($q2) use ($month, $year) {
                        $q2->where('billing_year', $year)
                            ->where('billing_month', '<=', $month);
                    });
            })
            ->sum('remaining_balance');

        $latestAdvances = AdvanceTransaction::where('owner_id', $ownerId)
            ->whereIn('id', function ($sub) use ($ownerId) {
                $sub->selectRaw('MAX(id)')
                    ->from('advance_transactions')
                    ->where('owner_id', $ownerId)
                    ->groupBy('tenant_id');
            })
            ->get();

        $totalAdvanceBalance = round((float) $latestAdvances->sum('balance_after'), 2);

        return [
            'filters' => [
                'month' => $month,
                'year' => $year,
                'property_id' => $propertyId,
                'period_label' => Carbon::create($year, $month, 1)->format('F Y'),
            ],
            'property_overview' => [
                'total_properties' => $totalProperties,
                'total_rooms' => $totalRooms,
                'occupied_rooms' => $occupiedRooms,
                'vacant_rooms' => $vacantRooms,
                'active_tenants' => count($activeTenantIds),
            ],
            'rent_overview' => [
                'total_expected_rent' => round($totalExpectedRent, 2),
                'total_rent_collected' => round($totalRentCollected, 2),
                'total_rent_pending' => $totalRentPending,
                'partially_paid_rent' => round($partiallyPaidRent, 2),
            ],
            'electricity_overview' => [
                'total_units_consumed' => $totalUnitsConsumed,
                'total_electricity_charges' => round($totalElectricityCharges, 2),
                'electricity_amount_collected' => round($electricityCollected, 2),
                'electricity_amount_pending' => $electricityPending,
                'rooms_missing_meter_readings_count' => count($roomsMissingReadings),
                'rooms_missing_meter_readings' => $roomsMissingReadings,
            ],
            'financial_overview' => [
                'total_monthly_collection' => round($totalMonthlyCollection, 2),
                'total_outstanding_amount' => round($totalOutstandingAmount, 2),
                'total_tenant_advance_balance' => $totalAdvanceBalance,
                'total_refundable_advance' => $totalAdvanceBalance,
            ],
            'monthly_income_summary' => $this->buildMonthlyIncomeSummary($ownerId, $month, $year, $propertyId),
            'room_wise_status' => $roomWiseStatus,
        ];
    }

    protected function resolveComponentStatus(
        float $amount,
        float $paid,
        float $billRemaining,
        float $creditsOrAdvance,
        string $billStatus
    ): string {
        if ($billStatus === 'draft') {
            return 'not_generated';
        }
        if ($amount <= 0.0) {
            return $billStatus === 'paid' ? 'paid' : 'not_generated';
        }
        if ($billRemaining <= 0.0 || $paid >= $amount) {
            return 'paid';
        }
        if ($paid > 0.0 || $creditsOrAdvance > 0.0) {
            return 'partially_paid';
        }

        return 'pending';
    }

    protected function buildMonthlyIncomeSummary(int $ownerId, int $month, int $year, ?int $propertyId = null): array
    {
        $cursor = Carbon::create($year, $month, 1)->subMonths(5);
        $summary = [];

        for ($i = 0; $i < 6; $i++) {
            $m = (int) $cursor->month;
            $y = (int) $cursor->year;
            $start = $cursor->copy()->startOfMonth()->toDateString();
            $end = $cursor->copy()->endOfMonth()->toDateString();

            $bills = MonthlyBill::where('owner_id', $ownerId)
                ->when($propertyId !== null, function ($q) use ($propertyId) {
                    $q->where('property_id', $propertyId);
                })
                ->where('billing_year', $y)
                ->where('billing_month', $m)
                ->where('status', '!=', 'cancelled')
                ->get();

            $collected = (float) Payment::where('owner_id', $ownerId)
                ->when($propertyId !== null, function ($q) use ($propertyId) {
                    $q->where('property_id', $propertyId);
                })
                ->where('is_reversed', false)
                ->whereBetween('payment_date', [$start, $end])
                ->sum('amount');

            $summary[] = [
                'month' => $m,
                'year' => $y,
                'label' => $cursor->format('M Y'),
                'expected_total' => round((float) $bills->sum('rent_amount') + (float) $bills->sum('electricity_amount') + (float) $bills->sum('other_charges'), 2),
                'rent_collected' => round((float) $bills->sum('rent_paid'), 2),
                'electricity_collected' => round((float) $bills->sum('electricity_paid'), 2),
                'total_collected' => round($collected, 2),
            ];

            $cursor->addMonth();
        }

        return $summary;
    }
}
