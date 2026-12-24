<?php

namespace App\Services;

use App\Models\AdvanceTransaction;
use App\Models\MeterReading;
use App\Models\MonthlyBill;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\Tenant;
use Carbon\Carbon;

class ReportService
{
    /**
     * @var AdvanceService
     */
    protected $advanceService;

    public function __construct(AdvanceService $advanceService)
    {
        $this->advanceService = $advanceService;
    }

    public function monthlyIncomeAndCollection(int $ownerId, array $filters): array
    {
        $month = (int) ($filters['month'] ?? now()->month);
        $year = (int) ($filters['year'] ?? now()->year);
        $propertyId = isset($filters['property_id']) ? (int) $filters['property_id'] : null;

        $bills = MonthlyBill::where('owner_id', $ownerId)
            ->when($propertyId !== null, function ($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            })
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->where('status', '!=', 'cancelled')
            ->with(['room:id,room_number,floor_number', 'tenant:id,full_name,mobile'])
            ->orderBy('room_id')
            ->get();

        $start = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $payments = Payment::where('owner_id', $ownerId)
            ->when($propertyId !== null, function ($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            })
            ->where('is_reversed', false)
            ->whereBetween('payment_date', [$start, $end])
            ->with(['room:id,room_number', 'tenant:id,full_name'])
            ->orderByDesc('payment_date')
            ->get();

        return [
            'period' => Carbon::create($year, $month, 1)->format('F Y'),
            'summary' => [
                'expected_rent' => round((float) $bills->sum('rent_amount'), 2),
                'rent_collected' => round((float) $bills->sum('rent_paid'), 2),
                'expected_electricity' => round((float) $bills->sum('electricity_amount'), 2),
                'electricity_collected' => round((float) $bills->sum('electricity_paid'), 2),
                'other_charges' => round((float) $bills->sum('other_charges'), 2),
                'advance_adjusted' => round((float) $bills->sum('advance_adjusted'), 2),
                'total_billed_payable' => round((float) $bills->sum('total_payable'), 2),
                'total_cash_received' => round((float) $payments->sum('amount'), 2),
                'total_remaining' => round((float) $bills->sum('remaining_balance'), 2),
            ],
            'bills' => $bills,
            'payments' => $payments,
        ];
    }

    public function pendingDues(int $ownerId, array $filters): array
    {
        $query = MonthlyBill::where('owner_id', $ownerId)
            ->whereIn('status', ['finalized', 'partially_paid'])
            ->where('remaining_balance', '>', 0)
            ->with(['room:id,room_number,floor_number', 'tenant:id,full_name,mobile', 'tenancy:id,move_in_date,move_out_date,status']);

        if (!empty($filters['property_id'])) {
            $query->where('property_id', (int) $filters['property_id']);
        }
        if (!empty($filters['room_id'])) {
            $query->where('room_id', (int) $filters['room_id']);
        }
        if (!empty($filters['tenant_id'])) {
            $query->where('tenant_id', (int) $filters['tenant_id']);
        }
        if (!empty($filters['month'])) {
            $query->where('billing_month', (int) $filters['month']);
        }
        if (!empty($filters['year'])) {
            $query->where('billing_year', (int) $filters['year']);
        }

        $bills = $query->orderByDesc('billing_year')->orderByDesc('billing_month')->get();

        return [
            'total_pending' => round((float) $bills->sum('remaining_balance'), 2),
            'count' => $bills->count(),
            'items' => $bills,
        ];
    }

    public function electricityReport(int $ownerId, array $filters): array
    {
        $month = isset($filters['month']) ? (int) $filters['month'] : null;
        $year = isset($filters['year']) ? (int) $filters['year'] : null;

        $query = MeterReading::whereHas('room.property', function ($q) use ($ownerId, $filters) {
            $q->where('owner_id', $ownerId);
            if (!empty($filters['property_id'])) {
                $q->where('id', (int) $filters['property_id']);
            }
        })
            ->where('status', 'approved')
            ->whereIn('reading_type', ['regular', 'closing', 'correction'])
            ->with(['room:id,room_number', 'meter:id,meter_number', 'tenancy.tenant:id,full_name']);

        if ($month !== null) {
            $query->where('billing_month', $month);
        }
        if ($year !== null) {
            $query->where('billing_year', $year);
        }
        if (!empty($filters['room_id'])) {
            $query->where('room_id', (int) $filters['room_id']);
        }
        if (!empty($filters['from_date']) && !empty($filters['to_date'])) {
            $query->whereBetween('reading_date', [$filters['from_date'], $filters['to_date']]);
        }

        $readings = $query->orderByDesc('reading_date')->orderByDesc('id')->get();

        return [
            'total_units' => round((float) $readings->sum('units_consumed'), 2),
            'total_charges' => round((float) $readings->sum('total_amount'), 2),
            'readings' => $readings,
        ];
    }

    public function roomWiseReport(int $ownerId, array $filters): array
    {
        $rooms = Room::whereHas('property', function ($q) use ($ownerId, $filters) {
            $q->where('owner_id', $ownerId);
            if (!empty($filters['property_id'])) {
                $q->where('id', (int) $filters['property_id']);
            }
        })
            ->where('is_archived', false)
            ->with(['property:id,name', 'activeTenancy.tenant:id,full_name,mobile'])
            ->orderBy('room_number')
            ->get();

        $rows = [];
        foreach ($rooms as $room) {
            $billed = (float) $room->monthlyBills()->where('status', '!=', 'cancelled')->sum('total_payable');
            $collected = (float) $room->payments()->where('is_reversed', false)->sum('amount');
            $pending = (float) $room->monthlyBills()->whereIn('status', ['finalized', 'partially_paid'])->sum('remaining_balance');

            $rows[] = [
                'room_id' => $room->id,
                'room_number' => $room->room_number,
                'floor_number' => $room->floor_number,
                'property_name' => $room->property ? $room->property->name : null,
                'status' => $room->status,
                'monthly_rent' => (float) $room->monthly_rent,
                'current_tenant' => $room->activeTenancy && $room->activeTenancy->tenant ? $room->activeTenancy->tenant->full_name : null,
                'total_billed' => round($billed, 2),
                'total_collected' => round($collected, 2),
                'pending_dues' => round($pending, 2),
            ];
        }

        return [
            'occupied_count' => $rooms->where('status', 'occupied')->count(),
            'vacant_count' => $rooms->where('status', 'vacant')->count(),
            'maintenance_count' => $rooms->where('status', 'maintenance')->count(),
            'rooms' => $rows,
        ];
    }

    public function tenantWiseAndAdvanceReport(int $ownerId): array
    {
        $tenants = Tenant::where('owner_id', $ownerId)
            ->with(['activeTenancy.room:id,room_number'])
            ->orderBy('full_name')
            ->get();

        $rows = [];
        foreach ($tenants as $tenant) {
            $paid = (float) $tenant->payments()->where('is_reversed', false)->sum('amount');
            $pending = (float) $tenant->monthlyBills()->whereIn('status', ['finalized', 'partially_paid'])->sum('remaining_balance');
            $advance = $this->advanceService->getBalance($tenant->id);

            $rows[] = [
                'tenant_id' => $tenant->id,
                'full_name' => $tenant->full_name,
                'mobile' => $tenant->mobile,
                'masked_aadhaar' => $tenant->masked_aadhaar,
                'current_room' => $tenant->activeTenancy && $tenant->activeTenancy->room ? $tenant->activeTenancy->room->room_number : null,
                'total_paid' => round($paid, 2),
                'pending_dues' => round($pending, 2),
                'advance_balance' => round($advance, 2),
            ];
        }

        return [
            'total_advance_balance' => round((float) collect($rows)->sum('advance_balance'), 2),
            'total_pending_dues' => round((float) collect($rows)->sum('pending_dues'), 2),
            'tenants' => $rows,
        ];
    }

    public function tenantLedger(Tenant $tenant): array
    {
        $tenancies = $tenant->tenancies()->with('room:id,room_number,floor_number')->orderByDesc('move_in_date')->get();
        $bills = $tenant->monthlyBills()->with(['room:id,room_number', 'items', 'adjustments'])->orderByDesc('billing_year')->orderByDesc('billing_month')->get();
        $payments = $tenant->payments()->with(['room:id,room_number', 'allocations'])->orderByDesc('payment_date')->orderByDesc('id')->get();
        $advances = $tenant->advanceTransactions()->orderByDesc('id')->get();

        return [
            'tenant' => [
                'id' => $tenant->id,
                'full_name' => $tenant->full_name,
                'mobile' => $tenant->mobile,
                'masked_aadhaar' => $tenant->masked_aadhaar,
            ],
            'summary' => [
                'total_billed' => round((float) $bills->where('status', '!=', 'cancelled')->sum('total_payable'), 2),
                'total_paid' => round((float) $payments->where('is_reversed', false)->sum('amount'), 2),
                'pending_dues' => round((float) $bills->whereIn('status', ['finalized', 'partially_paid'])->sum('remaining_balance'), 2),
                'advance_balance' => $this->advanceService->getBalance($tenant->id),
            ],
            'tenancies' => $tenancies,
            'bills' => $bills,
            'payments' => $payments,
            'advance_transactions' => $advances,
        ];
    }

    public function roomLedger(Room $room): array
    {
        $tenancies = $room->tenancies()->with('tenant:id,full_name,mobile')->orderByDesc('move_in_date')->get();
        $bills = $room->monthlyBills()->with(['tenant:id,full_name'])->orderByDesc('billing_year')->orderByDesc('billing_month')->get();
        $payments = $room->payments()->with(['tenant:id,full_name', 'allocations'])->orderByDesc('payment_date')->orderByDesc('id')->get();
        $readings = $room->meterReadings()->with(['meter:id,meter_number', 'tenancy.tenant:id,full_name'])->orderByDesc('reading_date')->orderByDesc('id')->get();

        return [
            'room' => $room->load('property:id,name'),
            'tenancies' => $tenancies,
            'bills' => $bills,
            'payments' => $payments,
            'meter_readings' => $readings,
        ];
    }
}
