<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElectricityMeter;
use App\Models\ElectricityRate;
use App\Models\MeterEvent;
use App\Models\MeterReading;
use App\Models\MonthlyBill;
use App\Models\Property;
use App\Models\Room;
use App\Services\DocumentService;
use App\Services\ElectricityService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeterController extends Controller
{
    /**
     * @var ElectricityService
     */
    protected $electricityService;

    /**
     * @var DocumentService
     */
    protected $documentService;

    public function __construct(ElectricityService $electricityService, DocumentService $documentService)
    {
        $this->electricityService = $electricityService;
        $this->documentService = $documentService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $meters = ElectricityMeter::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })
            ->with([
                'property:id,name,default_electricity_rate',
                'room:id,room_number,floor_number,default_electricity_rate,status',
                'room.activeTenancy.tenant:id,full_name,mobile',
            ])
            ->orderBy('property_id')
            ->orderBy('room_id')
            ->get()
            ->map(function ($meter) {
                $meter->last_approved_reading = $this->electricityService->getLastApprovedReadingValue($meter);
                $meter->current_rate = $meter->room
                    ? $this->electricityService->resolveRate($meter->room, now()->toDateString())
                    : (float) ($meter->default_rate ?: 0);
                return $meter;
            });

        return $this->successResponse($meters, 'Electricity meters retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'property_id' => 'required|integer|exists:properties,id',
            'room_id' => 'nullable|integer|exists:rooms,id',
            'meter_number' => 'required|string|max:100',
            'meter_type' => 'nullable|in:single_phase,three_phase,sub_meter,smart_meter',
            'installation_date' => 'nullable|date',
            'initial_reading' => 'nullable|numeric|min:0',
            'default_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $property = Property::where('owner_id', $ownerId)->findOrFail($validated['property_id']);
        if (!empty($validated['room_id'])) {
            Room::where('property_id', $property->id)->findOrFail($validated['room_id']);
        }

        $meter = ElectricityMeter::create([
            'property_id' => $property->id,
            'room_id' => $validated['room_id'] ?? null,
            'meter_number' => $validated['meter_number'],
            'meter_type' => $validated['meter_type'] ?? 'sub_meter',
            'installation_date' => $validated['installation_date'] ?? now()->toDateString(),
            'initial_reading' => $validated['initial_reading'] ?? 0,
            'status' => 'active',
            'default_rate' => $validated['default_rate'] ?? $property->default_electricity_rate,
            'notes' => $validated['notes'] ?? null,
        ]);

        MeterEvent::create([
            'meter_id' => $meter->id,
            'room_id' => $meter->room_id,
            'event_type' => 'installed',
            'event_date' => $meter->installation_date,
            'new_meter_number' => $meter->meter_number,
            'initial_new_reading' => $meter->initial_reading,
            'reason' => 'Meter added',
            'recorded_by' => $ownerId,
        ]);

        return $this->successResponse($meter->load(['property', 'room']), 'Meter created successfully.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $meter = ElectricityMeter::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($id);

        $validated = $request->validate([
            'meter_number' => 'sometimes|required|string|max:100',
            'meter_type' => 'sometimes|in:single_phase,three_phase,sub_meter,smart_meter',
            'status' => 'sometimes|in:active,inactive,replaced,faulty',
            'default_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $meter->update($validated);

        return $this->successResponse($meter->fresh(['property', 'room']), 'Meter updated successfully.');
    }

    public function readings(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $meter = ElectricityMeter::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->with(['room.activeTenancy.tenant'])->findOrFail($id);

        $readings = $meter->readings()
            ->with(['tenancy.tenant:id,full_name,mobile'])
            ->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->get();

        $paidBills = MonthlyBill::where('room_id', $meter->room_id)
            ->where('total_paid', '>', 0)
            ->get(['tenancy_id', 'billing_month', 'billing_year']);

        $readings->transform(function ($r) use ($paidBills) {
            $r->has_paid_bill = $paidBills->contains(function ($b) use ($r) {
                return (int) $b->billing_month === (int) $r->billing_month
                    && (int) $b->billing_year === (int) $r->billing_year
                    && ($r->tenancy_id === null || (int) $b->tenancy_id === (int) $r->tenancy_id);
            });
            return $r;
        });

        $lastReading = $this->electricityService->getLastApprovedReadingValue($meter);
        $billingMonth = $request->filled('month') ? (int) $request->input('month') : null;
        $billingYear = $request->filled('year') ? (int) $request->input('year') : null;
        $rate = $meter->room
            ? $this->electricityService->resolveRate(
                $meter->room,
                $request->input('reading_date', now()->toDateString()),
                $billingMonth,
                $billingYear
            )
            : (float) ($meter->default_rate ?: 0);

        return $this->successResponse([
            'meter' => $meter,
            'suggested_previous_reading' => $lastReading,
            'applicable_rate' => $rate,
            'readings' => $readings,
        ], 'Meter readings retrieved.');
    }

    public function previewReading(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $meter = ElectricityMeter::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->with('room.property')->findOrFail($id);

        $validated = $request->validate([
            'current_reading' => 'required|numeric|min:0',
            'reading_date' => 'nullable|date',
            'previous_reading' => 'nullable|numeric|min:0',
            'rate_per_unit' => 'nullable|numeric|min:0',
            'maintenance_amount' => 'nullable|numeric|min:0',
            'billing_month' => 'nullable|integer|min:1|max:12',
            'billing_year' => 'nullable|integer|min:2000|max:2100',
        ]);

        $preview = $this->electricityService->previewReading(
            $meter,
            (float) $validated['current_reading'],
            $validated['reading_date'] ?? now()->toDateString(),
            isset($validated['previous_reading']) ? (float) $validated['previous_reading'] : null,
            isset($validated['rate_per_unit']) ? (float) $validated['rate_per_unit'] : null,
            isset($validated['maintenance_amount']) ? (float) $validated['maintenance_amount'] : 0.0,
            isset($validated['billing_month']) ? (int) $validated['billing_month'] : null,
            isset($validated['billing_year']) ? (int) $validated['billing_year'] : null
        );

        return $this->successResponse($preview, 'Meter reading preview calculated.');
    }

    public function storeReading(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $meter = ElectricityMeter::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->with('room.property')->findOrFail($id);

        $validated = $request->validate([
            'reading_date' => 'required|date',
            'billing_month' => 'nullable|integer|min:1|max:12',
            'billing_year' => 'nullable|integer|min:2000|max:2100',
            'reading_type' => 'nullable|in:regular,opening,closing,correction,meter_reset',
            'previous_reading' => 'nullable|numeric|min:0',
            'current_reading' => 'required|numeric|min:0',
            'rate_per_unit' => 'nullable|numeric|min:0',
            'maintenance_amount' => 'nullable|numeric|min:0',
            'tenancy_id' => 'nullable|integer|exists:tenancies,id',
            'correction_of_id' => 'nullable|integer|exists:meter_readings,id',
            'correction_reason' => 'nullable|string|max:500',
            'remarks' => 'nullable|string|max:1000',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($request->hasFile('photo')) {
            $validated['photo_path'] = $this->documentService->uploadMeterPhoto($request->file('photo'), $meter->id);
        }

        $reading = $this->electricityService->recordReading($meter, $validated, $ownerId);
        $reading->load(['meter', 'room', 'tenancy.tenant']);

        return $this->successResponse($reading, 'Meter reading saved successfully.', 201);
    }

    public function updateReading(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $reading = MeterReading::whereHas('meter.property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($id);

        $validated = $request->validate([
            'reading_date' => 'sometimes|required|date',
            'billing_month' => 'sometimes|required|integer|min:1|max:12',
            'billing_year' => 'sometimes|required|integer|min:2000|max:2100',
            'previous_reading' => 'sometimes|required|numeric|min:0',
            'current_reading' => 'sometimes|required|numeric|min:0',
            'rate_per_unit' => 'sometimes|required|numeric|min:0',
            'maintenance_amount' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $result = $this->electricityService->updateReading($reading, $validated, $ownerId);

        return $this->successResponse($result, 'Meter reading updated successfully.');
    }

    public function storeEvent(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $meter = ElectricityMeter::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->with('property')->findOrFail($id);

        $validated = $request->validate([
            'event_type' => 'required|in:replaced,reset,repaired,decommissioned',
            'event_date' => 'required|date',
            'new_meter_number' => 'nullable|string|max:100',
            'meter_type' => 'nullable|in:single_phase,three_phase,sub_meter,smart_meter',
            'final_old_reading' => 'nullable|numeric|min:0',
            'initial_new_reading' => 'nullable|numeric|min:0',
            'reason' => 'required|string|max:1000',
        ]);

        $result = $this->electricityService->recordMeterEvent($meter, $validated, $ownerId);

        return $this->successResponse($result, 'Meter event recorded successfully.', 201);
    }

    public function missingReadings(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;
        $month = (int) $request->input('month', now()->month);
        $year = (int) $request->input('year', now()->year);

        $periodStart = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $rooms = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })
            ->where('is_archived', false)
            ->whereHas('activeMeter')
            ->whereHas('tenancies', function ($q) use ($periodStart, $periodEnd) {
                $q->where('status', '!=', 'cancelled')
                    ->where('move_in_date', '<=', $periodEnd)
                    ->where(function ($q2) use ($periodStart) {
                        $q2->whereNull('move_out_date')->orWhere('move_out_date', '>=', $periodStart);
                    });
            })
            ->whereDoesntHave('meterReadings', function ($q) use ($month, $year) {
                $q->where('billing_year', $year)
                    ->where('billing_month', $month)
                    ->where('status', 'approved')
                    ->whereIn('reading_type', ['regular', 'closing']);
            })
            ->with(['activeMeter', 'activeTenancy.tenant:id,full_name,mobile'])
            ->get();

        return $this->successResponse($rooms, 'Missing meter readings retrieved.');
    }

    public function rates(Request $request): JsonResponse
    {
        $rates = ElectricityRate::where('owner_id', $request->user()->id)
            ->with(['property:id,name', 'room:id,room_number'])
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        return $this->successResponse($rates, 'Electricity rates retrieved.');
    }

    public function storeRate(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'property_id' => 'nullable|integer|exists:properties,id',
            'room_id' => 'nullable|integer|exists:rooms,id',
            'rate_per_unit' => 'required|numeric|min:0',
            'billing_month' => 'nullable|integer|min:1|max:12',
            'billing_year' => 'nullable|integer|min:2000|max:2100',
            'effective_from' => 'required_without_all:billing_month,billing_year|nullable|date',
            'effective_to' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ]);

        if (!empty($validated['property_id'])) {
            Property::where('owner_id', $ownerId)->findOrFail($validated['property_id']);
        }
        if (!empty($validated['room_id'])) {
            Room::whereHas('property', function ($q) use ($ownerId) {
                $q->where('owner_id', $ownerId);
            })->findOrFail($validated['room_id']);
        }

        $billingMonth = isset($validated['billing_month']) ? (int) $validated['billing_month'] : null;
        $billingYear = isset($validated['billing_year']) ? (int) $validated['billing_year'] : null;

        if ($billingMonth !== null && $billingYear !== null) {
            $periodStart = Carbon::create($billingYear, $billingMonth, 1)->startOfMonth()->toDateString();
            $periodEnd = Carbon::create($billingYear, $billingMonth, 1)->endOfMonth()->toDateString();

            $rate = ElectricityRate::updateOrCreate(
                [
                    'owner_id' => $ownerId,
                    'property_id' => $validated['property_id'] ?? null,
                    'room_id' => $validated['room_id'] ?? null,
                    'billing_year' => $billingYear,
                    'billing_month' => $billingMonth,
                ],
                [
                    'rate_per_unit' => $validated['rate_per_unit'],
                    'effective_from' => $periodStart,
                    'effective_to' => $periodEnd,
                    'notes' => $validated['notes'] ?? null,
                ]
            );
        } else {
            $rate = ElectricityRate::create([
                'owner_id' => $ownerId,
                'property_id' => $validated['property_id'] ?? null,
                'room_id' => $validated['room_id'] ?? null,
                'rate_per_unit' => $validated['rate_per_unit'],
                'effective_from' => $validated['effective_from'],
                'effective_to' => $validated['effective_to'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);
        }

        return $this->successResponse($rate->load(['property:id,name', 'room:id,room_number']), 'Electricity rate saved successfully.', 201);
    }

    public function updateRate(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $rate = ElectricityRate::where('owner_id', $ownerId)->findOrFail($id);

        $validated = $request->validate([
            'property_id' => 'nullable|integer|exists:properties,id',
            'room_id' => 'nullable|integer|exists:rooms,id',
            'rate_per_unit' => 'sometimes|required|numeric|min:0',
            'billing_month' => 'nullable|integer|min:1|max:12',
            'billing_year' => 'nullable|integer|min:2000|max:2100',
            'effective_from' => 'sometimes|required|date',
            'effective_to' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ]);

        if (!empty($validated['property_id'])) {
            Property::where('owner_id', $ownerId)->findOrFail($validated['property_id']);
        }
        if (!empty($validated['room_id'])) {
            Room::whereHas('property', function ($q) use ($ownerId) {
                $q->where('owner_id', $ownerId);
            })->findOrFail($validated['room_id']);
        }

        $rate->update($validated);

        return $this->successResponse($rate->fresh(['property:id,name', 'room:id,room_number']), 'Electricity rate updated successfully.');
    }

    public function deleteRate(Request $request, int $id): JsonResponse
    {
        $rate = ElectricityRate::where('owner_id', $request->user()->id)->findOrFail($id);
        $rate->delete();

        return $this->successResponse(null, 'Electricity rate deleted.');
    }
}
