<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TenancyService
{
    /**
     * @var ElectricityService
     */
    protected $electricityService;

    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(ElectricityService $electricityService, AuditService $auditService)
    {
        $this->electricityService = $electricityService;
        $this->auditService = $auditService;
    }

    /**
     * Assign a tenant to a room (move-in).
     */
    public function moveIn(Room $room, Tenant $tenant, array $data, int $ownerId): Tenancy
    {
        return DB::transaction(function () use ($room, $tenant, $data, $ownerId) {
            $lockedRoom = Room::where('id', $room->id)->lockForUpdate()->firstOrFail();

            if ($lockedRoom->is_archived || $lockedRoom->status === 'archived') {
                throw new DomainException('Cannot assign a tenant to an archived room.');
            }

            if ($lockedRoom->status === 'maintenance') {
                throw new DomainException('Cannot assign a tenant while room is under maintenance.');
            }

            if ($lockedRoom->activeTenancy()->exists()) {
                throw new DomainException('Room already has an active tenant. Complete move-out first.');
            }

            $moveInDate = Carbon::parse($data['move_in_date'])->toDateString();

            $overlapping = Tenancy::where('room_id', $lockedRoom->id)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($moveInDate) {
                    $q->whereNull('move_out_date')
                        ->orWhere('move_out_date', '>', $moveInDate);
                })
                ->where('move_in_date', '<=', $moveInDate)
                ->exists();

            if ($overlapping) {
                throw new DomainException('Move-in date overlaps with an existing tenancy record for this room.');
            }

            $activeMeter = $lockedRoom->activeMeter()->first();
            $openingReading = isset($data['opening_meter_reading'])
                ? round((float) $data['opening_meter_reading'], 2)
                : ($activeMeter ? $this->electricityService->getLastApprovedReadingValue($activeMeter) : 0.0);

            $tenancy = Tenancy::create([
                'owner_id' => $ownerId,
                'property_id' => $lockedRoom->property_id,
                'room_id' => $lockedRoom->id,
                'tenant_id' => $tenant->id,
                'move_in_date' => $moveInDate,
                'monthly_rent' => isset($data['monthly_rent']) ? round((float) $data['monthly_rent'], 2) : (float) $lockedRoom->monthly_rent,
                'security_deposit' => isset($data['security_deposit']) ? round((float) $data['security_deposit'], 2) : 0.0,
                'opening_meter_reading' => $openingReading,
                'proration_enabled' => (bool) ($data['proration_enabled'] ?? false),
                'billing_rules' => $data['billing_rules'] ?? null,
                'status' => 'active',
                'remarks' => $data['remarks'] ?? null,
            ]);

            $lockedRoom->update(['status' => 'occupied']);

            if ($activeMeter) {
                $lastMeterReading = $this->electricityService->getLastApprovedReadingValue($activeMeter);
                if ($openingReading < $lastMeterReading) {
                    throw new DomainException('Opening meter reading (' . $openingReading . ') cannot be less than last meter reading (' . $lastMeterReading . ').');
                }

                $this->electricityService->recordReading($activeMeter, [
                    'tenancy_id' => $tenancy->id,
                    'reading_date' => $moveInDate,
                    'reading_type' => 'opening',
                    'previous_reading' => $openingReading,
                    'current_reading' => $openingReading,
                    'remarks' => 'Opening meter reading for ' . $tenant->full_name,
                ], $ownerId);
            }

            $this->auditService->log('tenancy.move_in', Tenancy::class, $tenancy->id, null, $tenancy->toArray(), null, $ownerId);

            return $tenancy;
        });
    }

    /**
     * Close a tenancy (move-out), capturing closing meter reading and marking room vacant.
     */
    public function moveOut(Tenancy $tenancy, array $data, int $ownerId): Tenancy
    {
        return DB::transaction(function () use ($tenancy, $data, $ownerId) {
            $lockedTenancy = Tenancy::where('id', $tenancy->id)->lockForUpdate()->firstOrFail();

            if ($lockedTenancy->status !== 'active') {
                throw new DomainException('Only an active tenancy can be moved out.');
            }

            $moveOutDate = Carbon::parse($data['move_out_date'])->toDateString();
            if ($moveOutDate < $lockedTenancy->move_in_date->toDateString()) {
                throw new DomainException('Move-out date cannot be earlier than move-in date.');
            }

            $room = Room::where('id', $lockedTenancy->room_id)->lockForUpdate()->firstOrFail();
            $activeMeter = $room->activeMeter()->first();
            $closingReading = isset($data['closing_meter_reading'])
                ? round((float) $data['closing_meter_reading'], 2)
                : null;

            if ($activeMeter && $closingReading !== null) {
                $this->electricityService->recordReading($activeMeter, [
                    'tenancy_id' => $lockedTenancy->id,
                    'reading_date' => $moveOutDate,
                    'reading_type' => 'closing',
                    'current_reading' => $closingReading,
                    'remarks' => 'Final closing reading on move-out for ' . $lockedTenancy->tenant->full_name,
                ], $ownerId);
            }

            $old = $lockedTenancy->toArray();

            $lockedTenancy->update([
                'move_out_date' => $moveOutDate,
                'closing_meter_reading' => $closingReading,
                'status' => 'moved_out',
                'remarks' => $data['remarks'] ?? $lockedTenancy->remarks,
            ]);

            $room->update(['status' => 'vacant']);

            $this->auditService->log('tenancy.move_out', Tenancy::class, $lockedTenancy->id, $old, $lockedTenancy->fresh()->toArray(), $data['remarks'] ?? null, $ownerId);

            return $lockedTenancy->fresh(['room', 'tenant', 'meterReadings']);
        });
    }

    /**
     * Edit an existing tenancy record (dates, rent, deposit, meter readings, remarks).
     */
    public function updateTenancy(Tenancy $tenancy, array $data, int $ownerId): Tenancy
    {
        return DB::transaction(function () use ($tenancy, $data, $ownerId) {
            $locked = Tenancy::where('id', $tenancy->id)->lockForUpdate()->firstOrFail();
            $old = $locked->toArray();

            $moveInDate = isset($data['move_in_date'])
                ? Carbon::parse($data['move_in_date'])->toDateString()
                : $locked->move_in_date->toDateString();

            $moveOutDate = array_key_exists('move_out_date', $data)
                ? ($data['move_out_date'] ? Carbon::parse($data['move_out_date'])->toDateString() : null)
                : ($locked->move_out_date ? $locked->move_out_date->toDateString() : null);

            if ($moveOutDate !== null && $moveOutDate < $moveInDate) {
                throw new DomainException('Move-out date cannot be earlier than move-in date.');
            }

            $openingReading = array_key_exists('opening_meter_reading', $data) && $data['opening_meter_reading'] !== null
                ? round((float) $data['opening_meter_reading'], 2)
                : round((float) $locked->opening_meter_reading, 2);

            $closingReading = array_key_exists('closing_meter_reading', $data)
                ? ($data['closing_meter_reading'] !== null ? round((float) $data['closing_meter_reading'], 2) : null)
                : ($locked->closing_meter_reading !== null ? round((float) $locked->closing_meter_reading, 2) : null);

            if ($closingReading !== null && $closingReading < $openingReading) {
                throw new DomainException('Closing meter reading cannot be less than opening meter reading.');
            }

            $locked->update([
                'move_in_date' => $moveInDate,
                'move_out_date' => $moveOutDate,
                'monthly_rent' => isset($data['monthly_rent']) ? round((float) $data['monthly_rent'], 2) : $locked->monthly_rent,
                'security_deposit' => array_key_exists('security_deposit', $data) ? round((float) ($data['security_deposit'] ?? 0), 2) : $locked->security_deposit,
                'opening_meter_reading' => $openingReading,
                'closing_meter_reading' => $closingReading,
                'proration_enabled' => array_key_exists('proration_enabled', $data) ? (bool) $data['proration_enabled'] : $locked->proration_enabled,
                'remarks' => array_key_exists('remarks', $data) ? $data['remarks'] : $locked->remarks,
            ]);

            if (array_key_exists('opening_meter_reading', $data) && $data['opening_meter_reading'] !== null) {
                $openingRow = $locked->meterReadings()->where('reading_type', 'opening')->first();
                if ($openingRow) {
                    $openingRow->update([
                        'previous_reading' => $openingReading,
                        'current_reading' => $openingReading,
                        'reading_date' => $moveInDate,
                    ]);
                }
            }

            $this->auditService->log('tenancy.updated', Tenancy::class, $locked->id, $old, $locked->fresh()->toArray(), null, $ownerId);

            return $locked->fresh(['property:id,name', 'room:id,room_number,floor_number', 'tenant:id,full_name,mobile,aadhaar_last4', 'meterReadings']);
        });
    }
}
