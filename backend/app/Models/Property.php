<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Property extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'name',
        'address',
        'city',
        'state',
        'postal_code',
        'default_electricity_rate',
        'default_billing_day',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'default_electricity_rate' => 'float',
        'default_billing_day' => 'integer',
        'is_active' => 'boolean',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function rooms()
    {
        return $this->hasMany(Room::class);
    }

    public function meters()
    {
        return $this->hasMany(ElectricityMeter::class);
    }

    public function electricityRates()
    {
        return $this->hasMany(ElectricityRate::class);
    }

    public function tenancies()
    {
        return $this->hasMany(Tenancy::class);
    }
}
