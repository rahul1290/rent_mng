<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'room_number',
        'floor_number',
        'description',
        'monthly_rent',
        'default_electricity_rate',
        'status',
        'is_archived',
    ];

    protected $casts = [
        'monthly_rent' => 'float',
        'default_electricity_rate' => 'float',
        'is_archived' => 'boolean',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function tenancies()
    {
        return $this->hasMany(Tenancy::class);
    }

    public function activeTenancy()
    {
        return $this->hasOne(Tenancy::class)->where('status', 'active');
    }

    public function meters()
    {
        return $this->hasMany(ElectricityMeter::class);
    }

    public function activeMeter()
    {
        return $this->hasOne(ElectricityMeter::class)->where('status', 'active');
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
