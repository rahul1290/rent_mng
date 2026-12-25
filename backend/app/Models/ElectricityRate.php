<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ElectricityRate extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'property_id',
        'room_id',
        'rate_per_unit',
        'effective_from',
        'effective_to',
        'billing_month',
        'billing_year',
        'notes',
    ];

    protected $casts = [
        'rate_per_unit' => 'float',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'billing_month' => 'integer',
        'billing_year' => 'integer',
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
}
