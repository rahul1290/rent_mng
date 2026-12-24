<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ElectricityMeter extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'room_id',
        'meter_number',
        'meter_type',
        'installation_date',
        'initial_reading',
        'status',
        'default_rate',
        'notes',
    ];

    protected $casts = [
        'installation_date' => 'date',
        'initial_reading' => 'float',
        'default_rate' => 'float',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function readings()
    {
        return $this->hasMany(MeterReading::class, 'meter_id');
    }

    public function events()
    {
        return $this->hasMany(MeterEvent::class, 'meter_id');
    }
}
