<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'monthly_bill_id',
        'bill_item_id',
        'component',
        'amount',
    ];

    protected $casts = [
        'amount' => 'float',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function monthlyBill()
    {
        return $this->belongsTo(MonthlyBill::class, 'monthly_bill_id');
    }

    public function billItem()
    {
        return $this->belongsTo(BillItem::class, 'bill_item_id');
    }
}
