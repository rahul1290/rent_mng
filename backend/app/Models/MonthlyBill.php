<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MonthlyBill extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'property_id',
        'room_id',
        'tenant_id',
        'tenancy_id',
        'bill_number',
        'billing_month',
        'billing_year',
        'period_start',
        'period_end',
        'rent_amount',
        'electricity_previous_reading',
        'electricity_current_reading',
        'electricity_units',
        'electricity_rate',
        'electricity_amount',
        'other_charges',
        'previous_outstanding',
        'advance_adjusted',
        'credits_amount',
        'total_payable',
        'rent_paid',
        'electricity_paid',
        'other_paid',
        'total_paid',
        'remaining_balance',
        'status',
        'generated_at',
        'finalized_at',
        'notes',
    ];

    protected $casts = [
        'billing_month' => 'integer',
        'billing_year' => 'integer',
        'period_start' => 'date',
        'period_end' => 'date',
        'rent_amount' => 'float',
        'electricity_previous_reading' => 'float',
        'electricity_current_reading' => 'float',
        'electricity_units' => 'float',
        'electricity_rate' => 'float',
        'electricity_amount' => 'float',
        'other_charges' => 'float',
        'previous_outstanding' => 'float',
        'advance_adjusted' => 'float',
        'credits_amount' => 'float',
        'total_payable' => 'float',
        'rent_paid' => 'float',
        'electricity_paid' => 'float',
        'other_paid' => 'float',
        'total_paid' => 'float',
        'remaining_balance' => 'float',
        'generated_at' => 'datetime',
        'finalized_at' => 'datetime',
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

    public function tenancy()
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function items()
    {
        return $this->hasMany(BillItem::class, 'bill_id');
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class, 'monthly_bill_id');
    }

    public function adjustments()
    {
        return $this->hasMany(BillAdjustment::class, 'monthly_bill_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'monthly_bill_id');
    }
}
