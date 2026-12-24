<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MeterEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'meter_id',
        'room_id',
        'event_type',
        'event_date',
        'old_meter_number',
        'new_meter_number',
        'final_old_reading',
        'initial_new_reading',
        'reason',
        'recorded_by',
    ];

    protected $casts = [
        'event_date' => 'date',
        'final_old_reading' => 'float',
        'initial_new_reading' => 'float',
    ];

    public function meter()
    {
        return $this->belongsTo(ElectricityMeter::class, 'meter_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
