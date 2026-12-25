<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ElectricityRate;
use App\Models\Property;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $properties = Property::where('owner_id', $request->user()->id)
            ->with(['electricityRates' => function ($q) {
                $q->whereNull('room_id')
                    ->orderByDesc('billing_year')
                    ->orderByDesc('billing_month')
                    ->orderByDesc('effective_from');
            }])
            ->withCount([
                'rooms',
                'rooms as occupied_rooms_count' => function ($q) {
                    $q->where('status', 'occupied');
                },
                'rooms as vacant_rooms_count' => function ($q) {
                    $q->where('status', 'vacant');
                },
            ])
            ->orderBy('name')
            ->get();

        return $this->successResponse($properties, 'Properties retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'default_electricity_rate' => 'required|numeric|min:0',
            'default_billing_day' => 'nullable|integer|min:1|max:28',
            'notes' => 'nullable|string|max:1000',
        ]);

        $property = Property::create([
            'owner_id' => $request->user()->id,
            'name' => $validated['name'],
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'default_electricity_rate' => $validated['default_electricity_rate'],
            'default_billing_day' => $validated['default_billing_day'] ?? 1,
            'notes' => $validated['notes'] ?? null,
            'is_active' => true,
        ]);

        return $this->successResponse($property->load('electricityRates'), 'Property created successfully.', 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $property = Property::where('owner_id', $request->user()->id)
            ->with([
                'rooms.activeTenancy.tenant',
                'rooms.activeMeter',
                'electricityRates' => function ($q) {
                    $q->whereNull('room_id')
                        ->orderByDesc('billing_year')
                        ->orderByDesc('billing_month')
                        ->orderByDesc('effective_from');
                },
            ])
            ->findOrFail($id);

        return $this->successResponse($property, 'Property retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $property = Property::where('owner_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'default_electricity_rate' => 'sometimes|required|numeric|min:0',
            'default_billing_day' => 'nullable|integer|min:1|max:28',
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ]);

        $property->update($validated);

        return $this->successResponse($property->fresh(), 'Property updated successfully.');
    }

    public function saveMonthlyRate(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $property = Property::where('owner_id', $ownerId)->findOrFail($id);

        $validated = $request->validate([
            'billing_month' => 'required|integer|min:1|max:12',
            'billing_year' => 'required|integer|min:2000|max:2100',
            'rate_per_unit' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $month = (int) $validated['billing_month'];
        $year = (int) $validated['billing_year'];
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $rate = ElectricityRate::updateOrCreate(
            [
                'owner_id' => $ownerId,
                'property_id' => $property->id,
                'room_id' => null,
                'billing_year' => $year,
                'billing_month' => $month,
            ],
            [
                'rate_per_unit' => $validated['rate_per_unit'],
                'effective_from' => $periodStart,
                'effective_to' => $periodEnd,
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return $this->successResponse($rate, 'Property monthly electricity rate saved successfully.', 201);
    }
}
