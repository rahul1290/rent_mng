<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'property_id',
        'room_id',
        'tenant_id',
        'tenancy_id',
        'monthly_bill_id',
        'receipt_number',
        'billing_month',
        'billing_year',
        'payment_date',
        'amount',
        'category',
        'payment_mode',
        'transaction_reference',
        'remarks',
        'is_reversed',
        'reversal_of_id',
        'recorded_by',
    ];

    protected $casts = [
        'billing_month' => 'integer',
        'billing_year' => 'integer',
        'payment_date' => 'date',
        'amount' => 'float',
        'is_reversed' => 'boolean',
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

    public function monthlyBill()
    {
        return $this->belongsTo(MonthlyBill::class, 'monthly_bill_id');
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function reversalOf()
    {
        return $this->belongsTo(Payment::class, 'reversal_of_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
