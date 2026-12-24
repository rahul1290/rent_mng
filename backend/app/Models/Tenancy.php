<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenancy extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'property_id',
        'room_id',
        'tenant_id',
        'move_in_date',
        'move_out_date',
        'monthly_rent',
        'security_deposit',
        'opening_meter_reading',
        'closing_meter_reading',
        'proration_enabled',
        'billing_rules',
        'status',
        'remarks',
    ];

    protected $casts = [
        'move_in_date' => 'date',
        'move_out_date' => 'date',
        'monthly_rent' => 'float',
        'security_deposit' => 'float',
        'opening_meter_reading' => 'float',
        'closing_meter_reading' => 'float',
        'proration_enabled' => 'boolean',
        'billing_rules' => 'array',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function meterReadings()
    {
        return $this->hasMany(MeterReading::class);
    }

    public function monthlyBills()
    {
        return $this->hasMany(MonthlyBill::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
