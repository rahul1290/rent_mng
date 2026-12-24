<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\AdvanceTransaction;
use App\Models\BillItem;
use App\Models\MonthlyBill;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class AdvanceService
{
    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(AuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    /**
     * Get the current advance balance for a tenant.
     */
    public function getBalance(int $tenantId): float
    {
        $latest = AdvanceTransaction::where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->first();

        return $latest ? round((float) $latest->balance_after, 2) : 0.0;
    }

    /**
     * Credit advance balance (e.g. from excess payment or direct advance deposit).
     */
    public function creditAdvance(
        Tenant $tenant,
        float $amount,
        string $transactionDate,
        int $userId,
        ?int $tenancyId = null,
        ?int $paymentId = null,
        ?string $paymentMode = null,
        ?string $reference = null,
        ?string $remarks = null,
        string $type = 'received'
    ): AdvanceTransaction {
        if ($amount <= 0) {
            throw new DomainException('Advance credit amount must be greater than zero.');
        }

        return DB::transaction(function () use (
            $tenant,
            $amount,
            $transactionDate,
            $userId,
            $tenancyId,
            $paymentId,
            $paymentMode,
            $reference,
            $remarks,
            $type
        ) {
            Tenant::where('id', $tenant->id)->lockForUpdate()->firstOrFail();

            $current = $this->getBalance($tenant->id);
            $newBalance = round($current + $amount, 2);

            $tx = AdvanceTransaction::create([
                'owner_id' => $tenant->owner_id,
                'tenant_id' => $tenant->id,
                'tenancy_id' => $tenancyId,
                'payment_id' => $paymentId,
                'transaction_type' => $type,
                'direction' => 'credit',
                'amount' => round($amount, 2),
                'balance_after' => $newBalance,
                'transaction_date' => $transactionDate,
                'payment_mode' => $paymentMode,
                'reference' => $reference,
                'remarks' => $remarks,
                'created_by' => $userId,
            ]);

            $this->auditService->log('advance.' . $type, AdvanceTransaction::class, $tx->id, ['balance' => $current], ['balance' => $newBalance], $remarks, $tenant->owner_id);

            return $tx;
        });
    }

    /**
     * Debit advance balance against a monthly bill.
     */
    public function adjustAgainstBill(
        Tenant $tenant,
        MonthlyBill $bill,
        float $amount,
        string $transactionDate,
        int $userId,
        ?string $remarks = null
    ): AdvanceTransaction {
        if ($amount <= 0) {
            throw new DomainException('Advance adjustment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($tenant, $bill, $amount, $transactionDate, $userId, $remarks) {
            Tenant::where('id', $tenant->id)->lockForUpdate()->firstOrFail();
            $lockedBill = MonthlyBill::where('id', $bill->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedBill->tenant_id !== (int) $tenant->id) {
                throw new DomainException('Bill does not belong to the selected tenant.');
            }

            if ($lockedBill->status === 'cancelled') {
                throw new DomainException('Cannot adjust advance on a cancelled bill.');
            }

            $currentAdvance = $this->getBalance($tenant->id);
            $applyAmount = round($amount, 2);

            if ($applyAmount > $currentAdvance + 0.001) {
                throw new DomainException('Insufficient advance balance. Available: ' . number_format($currentAdvance, 2));
            }

            if ($applyAmount > (float) $lockedBill->remaining_balance + 0.001) {
                throw new DomainException('Adjustment amount cannot exceed bill remaining balance (' . number_format((float) $lockedBill->remaining_balance, 2) . ').');
            }

            $newBalance = round($currentAdvance - $applyAmount, 2);

            $tx = AdvanceTransaction::create([
                'owner_id' => $tenant->owner_id,
                'tenant_id' => $tenant->id,
                'tenancy_id' => $lockedBill->tenancy_id,
                'monthly_bill_id' => $lockedBill->id,
                'transaction_type' => 'adjusted',
                'direction' => 'debit',
                'amount' => $applyAmount,
                'balance_after' => $newBalance,
                'transaction_date' => $transactionDate,
                'remarks' => $remarks ?: ('Adjusted against bill ' . $lockedBill->bill_number),
                'created_by' => $userId,
            ]);

            BillItem::create([
                'bill_id' => $lockedBill->id,
                'item_type' => 'advance_adjustment',
                'description' => 'Advance adjusted',
                'quantity' => 1,
                'unit_rate' => $applyAmount,
                'amount' => $applyAmount,
                'paid_amount' => 0,
            ]);

            $newAdvanceAdjusted = round((float) $lockedBill->advance_adjusted + $applyAmount, 2);
            $newTotalPayable = round(
                (float) $lockedBill->rent_amount
                + (float) $lockedBill->electricity_amount
                + (float) $lockedBill->other_charges
                + (float) $lockedBill->previous_outstanding
                - $newAdvanceAdjusted
                - (float) $lockedBill->credits_amount,
                2
            );
            $newTotalPayable = max(0.0, $newTotalPayable);
            $newRemaining = max(0.0, round((float) $lockedBill->remaining_balance - $applyAmount, 2));

            $status = $lockedBill->status;
            if ($lockedBill->status !== 'draft') {
                if ($newRemaining <= 0.0) {
                    $status = 'paid';
                } elseif ((float) $lockedBill->total_paid > 0 || $newAdvanceAdjusted > 0) {
                    $status = 'partially_paid';
                }
            }

            $lockedBill->update([
                'advance_adjusted' => $newAdvanceAdjusted,
                'total_payable' => $newTotalPayable,
                'remaining_balance' => $newRemaining,
                'status' => $status,
            ]);

            $this->auditService->log(
                'advance.adjusted',
                AdvanceTransaction::class,
                $tx->id,
                ['advance_balance' => $currentAdvance, 'bill_remaining' => $bill->remaining_balance],
                ['advance_balance' => $newBalance, 'bill_remaining' => $newRemaining],
                $remarks,
                $tenant->owner_id
            );

            return $tx;
        });
    }

    /**
     * Explicitly refund advance balance to a tenant.
     */
    public function refundAdvance(
        Tenant $tenant,
        float $amount,
        string $transactionDate,
        int $userId,
        ?int $tenancyId = null,
        ?string $paymentMode = 'cash',
        ?string $reference = null,
        ?string $remarks = null
    ): AdvanceTransaction {
        if ($amount <= 0) {
            throw new DomainException('Refund amount must be greater than zero.');
        }

        return DB::transaction(function () use (
            $tenant,
            $amount,
            $transactionDate,
            $userId,
            $tenancyId,
            $paymentMode,
            $reference,
            $remarks
        ) {
            Tenant::where('id', $tenant->id)->lockForUpdate()->firstOrFail();

            $current = $this->getBalance($tenant->id);
            $refund = round($amount, 2);

            if ($refund > $current + 0.001) {
                throw new DomainException('Cannot refund more than available advance balance (' . number_format($current, 2) . ').');
            }

            $newBalance = round($current - $refund, 2);

            $tx = AdvanceTransaction::create([
                'owner_id' => $tenant->owner_id,
                'tenant_id' => $tenant->id,
                'tenancy_id' => $tenancyId,
                'transaction_type' => 'refunded',
                'direction' => 'debit',
                'amount' => $refund,
                'balance_after' => $newBalance,
                'transaction_date' => $transactionDate,
                'payment_mode' => $paymentMode,
                'reference' => $reference,
                'remarks' => $remarks ?: 'Advance refunded to tenant',
                'created_by' => $userId,
            ]);

            $this->auditService->log('advance.refunded', AdvanceTransaction::class, $tx->id, ['balance' => $current], ['balance' => $newBalance], $remarks, $tenant->owner_id);

            return $tx;
        });
    }
}
