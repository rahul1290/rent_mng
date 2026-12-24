<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'full_name',
        'mobile',
        'alternate_mobile',
        'email',
        'permanent_address',
        'aadhaar_encrypted',
        'aadhaar_last4',
        'emergency_contact_name',
        'emergency_contact_mobile',
        'profile_photo_path',
        'remarks',
        'is_active',
    ];

    protected $hidden = [
        'aadhaar_encrypted',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function documents()
    {
        return $this->hasMany(TenantDocument::class);
    }

    public function tenancies()
    {
        return $this->hasMany(Tenancy::class);
    }

    public function activeTenancy()
    {
        return $this->hasOne(Tenancy::class)->where('status', 'active');
    }

    public function monthlyBills()
    {
        return $this->hasMany(MonthlyBill::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function advanceTransactions()
    {
        return $this->hasMany(AdvanceTransaction::class);
    }

    public function setAadhaarNumber(?string $aadhaar): void
    {
        $clean = $aadhaar !== null ? preg_replace('/\D/', '', $aadhaar) : '';
        if ($clean === '') {
            $this->attributes['aadhaar_encrypted'] = null;
            $this->attributes['aadhaar_last4'] = null;
            return;
        }

        $this->attributes['aadhaar_encrypted'] = Crypt::encryptString($clean);
        $this->attributes['aadhaar_last4'] = substr($clean, -4);
    }

    public function getMaskedAadhaarAttribute(): ?string
    {
        if (empty($this->aadhaar_last4)) {
            return null;
        }

        return 'XXXX-XXXX-' . $this->aadhaar_last4;
    }
}
