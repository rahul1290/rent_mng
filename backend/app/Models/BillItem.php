<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'bill_id',
        'item_type',
        'description',
        'quantity',
        'unit_rate',
        'amount',
        'paid_amount',
        'meter_reading_id',
    ];

    protected $casts = [
        'quantity' => 'float',
        'unit_rate' => 'float',
        'amount' => 'float',
        'paid_amount' => 'float',
    ];

    public function bill()
    {
        return $this->belongsTo(MonthlyBill::class, 'bill_id');
    }

    public function meterReading()
    {
        return $this->belongsTo(MeterReading::class, 'meter_reading_id');
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class, 'bill_item_id');
    }
}
