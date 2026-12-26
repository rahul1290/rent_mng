<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\ElectricityMeter;
use App\Models\MeterEvent;
use App\Models\Property;
use App\Models\Room;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(AuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $query = Room::query()
            ->whereHas('property', function ($q) use ($ownerId) {
                $q->where('owner_id', $ownerId);
            })
            ->with([
                'property:id,name,default_electricity_rate',
                'activeTenancy.tenant:id,full_name,mobile',
                'activeMeter:id,room_id,meter_number,initial_reading,default_rate,status',
            ]);

        if ($request->filled('property_id')) {
            $query->where('property_id', (int) $request->input('property_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        } elseif (!$request->boolean('include_archived')) {
            $query->where('is_archived', false);
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('room_number', 'like', $term)
                    ->orWhere('floor_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('activeTenancy.tenant', function ($tq) use ($term) {
                        $tq->where('full_name', 'like', $term)
                            ->orWhere('mobile', 'like', $term);
                    });
            });
        }

        $rooms = $query->orderBy('property_id')->orderBy('room_number')->get();

        return $this->successResponse($rooms, 'Rooms retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'property_id' => 'required|integer|exists:properties,id',
            'room_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('rooms', 'room_number')->where(function ($q) use ($request) {
                    return $q->where('property_id', (int) $request->input('property_id'));
                }),
            ],
            'floor_number' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:1000',
            'monthly_rent' => 'required|numeric|min:0',
            'default_electricity_rate' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:vacant,maintenance',
            'meter_number' => 'nullable|string|max:100',
            'initial_reading' => 'nullable|numeric|min:0',
            'meter_type' => 'nullable|in:single_phase,three_phase,sub_meter,smart_meter',
            'create_meter' => 'nullable|boolean',
        ]);

        $property = Property::where('owner_id', $ownerId)->findOrFail($validated['property_id']);

        $room = DB::transaction(function () use ($validated, $property, $ownerId) {
            $room = Room::create([
                'property_id' => $property->id,
                'room_number' => $validated['room_number'],
                'floor_number' => $validated['floor_number'] ?? null,
                'description' => $validated['description'] ?? null,
                'monthly_rent' => $validated['monthly_rent'],
                'default_electricity_rate' => $validated['default_electricity_rate'] ?? $property->default_electricity_rate,
                'status' => $validated['status'] ?? 'vacant',
                'is_archived' => false,
            ]);

            $createMeter = array_key_exists('create_meter', $validated) ? (bool) $validated['create_meter'] : true;
            if ($createMeter) {
                $meterNumber = !empty($validated['meter_number'])
                    ? $validated['meter_number']
                    : ('MTR-' . $property->id . '-' . $room->room_number);

                $meter = ElectricityMeter::create([
                    'property_id' => $property->id,
                    'room_id' => $room->id,
                    'meter_number' => $meterNumber,
                    'meter_type' => $validated['meter_type'] ?? 'sub_meter',
                    'installation_date' => now()->toDateString(),
                    'initial_reading' => $validated['initial_reading'] ?? 0,
                    'status' => 'active',
                    'default_rate' => $room->default_electricity_rate,
                ]);

                MeterEvent::create([
                    'meter_id' => $meter->id,
                    'room_id' => $room->id,
                    'event_type' => 'installed',
                    'event_date' => now()->toDateString(),
                    'new_meter_number' => $meter->meter_number,
                    'initial_new_reading' => $meter->initial_reading,
                    'reason' => 'Initial room meter setup',
                    'recorded_by' => $ownerId,
                ]);
            }

            $this->auditService->log('room.created', Room::class, $room->id, null, $room->toArray(), null, $ownerId);

            return $room;
        });

        $room->load(['property', 'activeMeter', 'activeTenancy.tenant']);

        return $this->successResponse($room, 'Room created successfully.', 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;

        $room = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })
            ->with([
                'property',
                'activeTenancy.tenant',
                'activeMeter',
                'meters',
            ])
            ->findOrFail($id);

        return $this->successResponse($room, 'Room retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;

        $room = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($id);

        $validated = $request->validate([
            'room_number' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('rooms', 'room_number')
                    ->where(function ($q) use ($room) {
                        return $q->where('property_id', $room->property_id);
                    })
                    ->ignore($room->id),
            ],
            'floor_number' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:1000',
            'monthly_rent' => 'sometimes|required|numeric|min:0',
            'default_electricity_rate' => 'nullable|numeric|min:0',
            'status' => 'sometimes|in:occupied,vacant,maintenance,archived',
            'meter_number' => 'nullable|string|max:100',
            'initial_reading' => 'nullable|numeric|min:0',
        ]);

        if (isset($validated['status']) && $validated['status'] === 'occupied' && !$room->activeTenancy()->exists()) {
            throw new DomainException('Cannot mark room as occupied without an active tenancy.');
        }

        if (isset($validated['status']) && $validated['status'] !== 'occupied' && $room->activeTenancy()->exists()) {
            throw new DomainException('Move out the active tenant before changing room status from occupied.');
        }

        $old = $room->toArray();
        $roomFields = collect($validated)->except(['meter_number', 'initial_reading'])->all();
        $room->update($roomFields);

        if (array_key_exists('meter_number', $validated) || array_key_exists('initial_reading', $validated)) {
            $meter = $room->activeMeter()->first();
            if ($meter) {
                $meterUpdates = [];
                if (!empty($validated['meter_number'])) {
                    $meterUpdates['meter_number'] = $validated['meter_number'];
                }
                if (array_key_exists('initial_reading', $validated) && $validated['initial_reading'] !== null) {
                    $meterUpdates['initial_reading'] = $validated['initial_reading'];
                }
                if (!empty($meterUpdates)) {
                    $meter->update($meterUpdates);
                }
            }
        }

        $this->auditService->log('room.updated', Room::class, $room->id, $old, $room->fresh()->toArray(), null, $ownerId);

        return $this->successResponse($room->fresh(['property', 'activeTenancy.tenant', 'activeMeter']), 'Room updated successfully.');
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;

        $room = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($id);

        if ($room->activeTenancy()->exists()) {
            throw new DomainException('Cannot archive a room that currently has an active tenant.');
        }

        $old = $room->toArray();
        $room->update([
            'status' => 'archived',
            'is_archived' => true,
        ]);

        $this->auditService->log('room.archived', Room::class, $room->id, $old, $room->fresh()->toArray(), $request->input('reason'), $ownerId);

        return $this->successResponse($room->fresh(), 'Room archived successfully.');
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;

        $room = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->with(['property', 'activeMeter'])->findOrFail($id);

        $tenancies = $room->tenancies()
            ->with('tenant:id,full_name,mobile,aadhaar_last4')
            ->orderByDesc('move_in_date')
            ->get();

        $bills = $room->monthlyBills()
            ->with(['tenant:id,full_name,mobile', 'tenancy:id,move_in_date,move_out_date'])
            ->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->get();

        $payments = $room->payments()
            ->with(['tenant:id,full_name,mobile', 'allocations'])
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $readings = $room->meterReadings()
            ->with(['meter:id,meter_number', 'tenancy.tenant:id,full_name'])
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->get();

        return $this->successResponse([
            'room' => $room,
            'tenancies' => $tenancies,
            'bills' => $bills,
            'payments' => $payments,
            'meter_readings' => $readings,
        ], 'Room history retrieved.');
    }
}
