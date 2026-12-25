<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MeterReading extends Model
{
    use HasFactory;

    protected $fillable = [
        'meter_id',
        'room_id',
        'tenancy_id',
        'billing_month',
        'billing_year',
        'reading_date',
        'reading_type',
        'previous_reading',
        'current_reading',
        'units_consumed',
        'rate_per_unit',
        'total_amount',
        'maintenance_amount',
        'photo_path',
        'status',
        'is_high_consumption',
        'correction_of_id',
        'correction_reason',
        'remarks',
        'recorded_by',
    ];

    protected $casts = [
        'billing_month' => 'integer',
        'billing_year' => 'integer',
        'reading_date' => 'date',
        'previous_reading' => 'float',
        'current_reading' => 'float',
        'units_consumed' => 'float',
        'rate_per_unit' => 'float',
        'total_amount' => 'float',
        'maintenance_amount' => 'float',
        'is_high_consumption' => 'boolean',
    ];

    public function meter()
    {
        return $this->belongsTo(ElectricityMeter::class, 'meter_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function tenancy()
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function correctionOf()
    {
        return $this->belongsTo(MeterReading::class, 'correction_of_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
