<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\Tenant;
use App\Services\TenancyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenancyController extends Controller
{
    /**
     * @var TenancyService
     */
    protected $tenancyService;

    public function __construct(TenancyService $tenancyService)
    {
        $this->tenancyService = $tenancyService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $query = Tenancy::where('owner_id', $ownerId)
            ->with([
                'property:id,name',
                'room:id,room_number,floor_number',
                'tenant:id,full_name,mobile,aadhaar_last4',
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('room_id')) {
            $query->where('room_id', (int) $request->input('room_id'));
        }
        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (int) $request->input('tenant_id'));
        }

        $tenancies = $query->orderByDesc('move_in_date')->orderByDesc('id')->get();

        return $this->successResponse($tenancies, 'Tenancies retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'room_id' => 'required|integer|exists:rooms,id',
            'tenant_id' => 'required|integer|exists:tenants,id',
            'move_in_date' => 'required|date',
            'monthly_rent' => 'nullable|numeric|min:0',
            'security_deposit' => 'nullable|numeric|min:0',
            'opening_meter_reading' => 'nullable|numeric|min:0',
            'proration_enabled' => 'nullable|boolean',
            'billing_rules' => 'nullable|array',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $room = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($validated['room_id']);

        $tenant = Tenant::where('owner_id', $ownerId)->findOrFail($validated['tenant_id']);

        $tenancy = $this->tenancyService->moveIn($room, $tenant, $validated, $ownerId);
        $tenancy->load(['room.property', 'tenant', 'meterReadings']);

        return $this->successResponse($tenancy, 'Tenant assigned to room successfully.', 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenancy = Tenancy::where('owner_id', $request->user()->id)
            ->with(['property', 'room.activeMeter', 'tenant', 'meterReadings', 'monthlyBills', 'payments'])
            ->findOrFail($id);

        return $this->successResponse($tenancy, 'Tenancy retrieved.');
    }

    public function moveOut(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $tenancy = Tenancy::where('owner_id', $ownerId)->findOrFail($id);

        $validated = $request->validate([
            'move_out_date' => 'required|date',
            'closing_meter_reading' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $updated = $this->tenancyService->moveOut($tenancy, $validated, $ownerId);

        return $this->successResponse($updated, 'Tenant moved out and room marked vacant.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $tenancy = Tenancy::where('owner_id', $ownerId)->findOrFail($id);

        $validated = $request->validate([
            'move_in_date' => 'sometimes|required|date',
            'move_out_date' => 'nullable|date',
            'monthly_rent' => 'sometimes|required|numeric|min:0',
            'security_deposit' => 'nullable|numeric|min:0',
            'opening_meter_reading' => 'nullable|numeric|min:0',
            'closing_meter_reading' => 'nullable|numeric|min:0',
            'proration_enabled' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $updated = $this->tenancyService->updateTenancy($tenancy, $validated, $ownerId);

        return $this->successResponse($updated, 'Tenancy updated successfully.');
    }
}
