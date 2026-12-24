<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillAdjustment extends Model
{
    use HasFactory;

    protected $fillable = [
        'monthly_bill_id',
        'adjustment_type',
        'component',
        'amount',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
    ];

    public function monthlyBill()
    {
        return $this->belongsTo(MonthlyBill::class, 'monthly_bill_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
