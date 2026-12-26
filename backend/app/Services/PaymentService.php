<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\BillItem;
use App\Models\MonthlyBill;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    /**
     * @var AdvanceService
     */
    protected $advanceService;

    /**
     * @var AuditService
     */
    protected $auditService;

    public function __construct(AdvanceService $advanceService, AuditService $auditService)
    {
        $this->advanceService = $advanceService;
        $this->auditService = $auditService;
    }

    /**
     * Record a payment, allocate across bill components, and credit any excess to advance.
     */
    public function recordPayment(array $data, int $userId): array
    {
        return DB::transaction(function () use ($data, $userId) {
            $tenant = Tenant::where('id', (int) $data['tenant_id'])->lockForUpdate()->firstOrFail();
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw new DomainException('Payment amount must be greater than zero.');
            }

            $category = $data['category'] ?? 'both';
            $paymentDate = Carbon::parse($data['payment_date'] ?? now()->toDateString())->toDateString();
            $paymentMode = $data['payment_mode'] ?? 'cash';

            $targetBill = null;
            if (!empty($data['monthly_bill_id'])) {
                $targetBill = MonthlyBill::where('id', (int) $data['monthly_bill_id'])
                    ->where('tenant_id', $tenant->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (in_array($targetBill->status, ['draft', 'cancelled'], true)) {
                    throw new DomainException('Finalize the bill before recording payments against it.');
                }
            }

            $tenancyId = $data['tenancy_id'] ?? ($targetBill ? $targetBill->tenancy_id : optional($tenant->activeTenancy)->id);
            $roomId = $data['room_id'] ?? ($targetBill ? $targetBill->room_id : optional($tenant->activeTenancy)->room_id);
            $propertyId = $targetBill
                ? $targetBill->property_id
                : ($tenant->activeTenancy ? $tenant->activeTenancy->property_id : null);

            if ($roomId === null || $propertyId === null) {
                throw new DomainException('Room and property context is required for recording a payment.');
            }

            $receiptNumber = 'RCPT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));

            $payment = Payment::create([
                'owner_id' => $tenant->owner_id,
                'property_id' => $propertyId,
                'room_id' => $roomId,
                'tenant_id' => $tenant->id,
                'tenancy_id' => $tenancyId,
                'monthly_bill_id' => $targetBill ? $targetBill->id : null,
                'receipt_number' => $receiptNumber,
                'billing_month' => $data['billing_month'] ?? ($targetBill ? $targetBill->billing_month : (int) Carbon::parse($paymentDate)->month),
                'billing_year' => $data['billing_year'] ?? ($targetBill ? $targetBill->billing_year : (int) Carbon::parse($paymentDate)->year),
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'category' => $category,
                'payment_mode' => $paymentMode,
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'is_reversed' => false,
                'recorded_by' => $userId,
            ]);

            $allocationSummary = $this->allocatePayment(
                $payment,
                $tenant,
                $targetBill,
                $tenancyId,
                $paymentDate,
                $amount,
                $category,
                $paymentMode,
                $data['transaction_reference'] ?? null,
                $data['remarks'] ?? null,
                $userId
            );

            $this->auditService->log(
                'payment.recorded',
                Payment::class,
                $payment->id,
                null,
                [
                    'payment' => $payment->toArray(),
                    'allocated_total' => $allocationSummary['allocated_total'],
                    'excess_to_advance' => $allocationSummary['excess_to_advance'],
                ],
                $data['remarks'] ?? null,
                $tenant->owner_id
            );

            return [
                'payment' => $payment->fresh(['allocations', 'room', 'tenant', 'monthlyBill']),
                'allocated_total' => $allocationSummary['allocated_total'],
                'excess_to_advance' => $allocationSummary['excess_to_advance'],
                'advance_balance' => $this->advanceService->getBalance($tenant->id),
            ];
        });
    }

    /**
     * Edit an existing non-reversed payment (date, amount, category, mode, reference, remarks).
     */
    public function updatePayment(Payment $payment, array $data, int $userId): array
    {
        return DB::transaction(function () use ($payment, $data, $userId) {
            $locked = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_reversed || $locked->reversal_of_id !== null) {
                throw new DomainException('Reversed or reversal payments cannot be edited.');
            }

            $tenant = Tenant::where('id', $locked->tenant_id)->lockForUpdate()->firstOrFail();
            $old = $locked->toArray();

            $newAmount = isset($data['amount']) ? round((float) $data['amount'], 2) : round((float) $locked->amount, 2);
            if ($newAmount <= 0) {
                throw new DomainException('Payment amount must be greater than zero.');
            }

            $newDate = isset($data['payment_date'])
                ? Carbon::parse($data['payment_date'])->toDateString()
                : ($locked->payment_date ? $locked->payment_date->toDateString() : now()->toDateString());
            $newCategory = $data['category'] ?? $locked->category;
            $newMode = $data['payment_mode'] ?? $locked->payment_mode;
            $newRef = array_key_exists('transaction_reference', $data) ? $data['transaction_reference'] : $locked->transaction_reference;
            $newRemarks = array_key_exists('remarks', $data) ? $data['remarks'] : $locked->remarks;
            $newBillId = array_key_exists('monthly_bill_id', $data) ? $data['monthly_bill_id'] : $locked->monthly_bill_id;

            $needsReallocation = abs($newAmount - (float) $locked->amount) > 0.001
                || $newCategory !== $locked->category
                || (int) ($newBillId ?? 0) !== (int) ($locked->monthly_bill_id ?? 0);

            if ($needsReallocation) {
                $this->undoPaymentImpact($locked, $userId, 'Updated payment ' . $locked->receipt_number, true);

                $targetBill = null;
                if (!empty($newBillId)) {
                    $targetBill = MonthlyBill::where('id', (int) $newBillId)
                        ->where('tenant_id', $tenant->id)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                $locked->update([
                    'monthly_bill_id' => $targetBill ? $targetBill->id : null,
                    'billing_month' => $data['billing_month'] ?? ($targetBill ? $targetBill->billing_month : $locked->billing_month),
                    'billing_year' => $data['billing_year'] ?? ($targetBill ? $targetBill->billing_year : $locked->billing_year),
                    'payment_date' => $newDate,
                    'amount' => $newAmount,
                    'category' => $newCategory,
                    'payment_mode' => $newMode,
                    'transaction_reference' => $newRef,
                    'remarks' => $newRemarks,
                ]);

                $allocationSummary = $this->allocatePayment(
                    $locked,
                    $tenant,
                    $targetBill,
                    $locked->tenancy_id,
                    $newDate,
                    $newAmount,
                    $newCategory,
                    $newMode,
                    $newRef,
                    $newRemarks,
                    $userId
                );
            } else {
                $locked->update([
                    'payment_date' => $newDate,
                    'payment_mode' => $newMode,
                    'transaction_reference' => $newRef,
                    'remarks' => $newRemarks,
                ]);

                $allocated = (float) $locked->allocations()->sum('amount');
                $allocationSummary = [
                    'allocated_total' => round($allocated, 2),
                    'excess_to_advance' => round(max(0.0, $newAmount - $allocated), 2),
                ];
            }

            $fresh = $locked->fresh(['allocations', 'room', 'tenant', 'monthlyBill']);
            $this->auditService->log('payment.updated', Payment::class, $fresh->id, $old, $fresh->toArray(), $newRemarks, $tenant->owner_id);

            return [
                'payment' => $fresh,
                'allocated_total' => $allocationSummary['allocated_total'],
                'excess_to_advance' => $allocationSummary['excess_to_advance'],
                'advance_balance' => $this->advanceService->getBalance($tenant->id),
            ];
        });
    }

    protected function allocatePayment(
        Payment $payment,
        Tenant $tenant,
        ?MonthlyBill $targetBill,
        ?int $tenancyId,
        string $paymentDate,
        float $amount,
        string $category,
        string $paymentMode,
        ?string $transactionReference,
        ?string $remarks,
        int $userId
    ): array {
        $remainingToAllocate = $amount;
        $allocatedTotal = 0.0;
        $excessToAdvance = 0.0;

        if ($category === 'advance') {
            $this->advanceService->creditAdvance(
                $tenant,
                $amount,
                $paymentDate,
                $userId,
                $tenancyId,
                $payment->id,
                $paymentMode,
                $transactionReference,
                $remarks ?: 'Advance payment received',
                'received'
            );
            $excessToAdvance = $amount;
        } else {
            $candidateBills = $this->getCandidateBills($tenant->id, $tenancyId, $targetBill);
            $allowedTypes = $this->allowedItemTypesForCategory($category);

            foreach ($candidateBills as $bill) {
                if ($remainingToAllocate <= 0.0) {
                    break;
                }

                $lockedBill = MonthlyBill::where('id', $bill->id)->lockForUpdate()->firstOrFail();
                if ((float) $lockedBill->remaining_balance <= 0.0) {
                    continue;
                }

                $items = BillItem::where('bill_id', $lockedBill->id)
                    ->whereIn('item_type', $allowedTypes)
                    ->orderBy('id')
                    ->get();

                $billRemainingCap = (float) $lockedBill->remaining_balance;

                foreach ($items as $item) {
                    if ($remainingToAllocate <= 0.0 || $billRemainingCap <= 0.0) {
                        break;
                    }

                    $itemUnpaid = round((float) $item->amount - (float) $item->paid_amount, 2);
                    if ($itemUnpaid <= 0.0) {
                        continue;
                    }

                    $allocAmount = round(min($remainingToAllocate, $itemUnpaid, $billRemainingCap), 2);
                    if ($allocAmount <= 0.0) {
                        continue;
                    }

                    $component = $this->mapItemTypeToComponent($item->item_type);

                    PaymentAllocation::create([
                        'payment_id' => $payment->id,
                        'monthly_bill_id' => $lockedBill->id,
                        'bill_item_id' => $item->id,
                        'component' => $component,
                        'amount' => $allocAmount,
                    ]);

                    $item->update([
                        'paid_amount' => round((float) $item->paid_amount + $allocAmount, 2),
                    ]);

                    $remainingToAllocate = round($remainingToAllocate - $allocAmount, 2);
                    $billRemainingCap = round($billRemainingCap - $allocAmount, 2);
                    $allocatedTotal = round($allocatedTotal + $allocAmount, 2);
                }

                $this->recalculateBillPaidTotals($lockedBill->id);
            }

            if ($remainingToAllocate > 0.001) {
                $excessToAdvance = $remainingToAllocate;
                $this->advanceService->creditAdvance(
                    $tenant,
                    $excessToAdvance,
                    $paymentDate,
                    $userId,
                    $tenancyId,
                    $payment->id,
                    $paymentMode,
                    $transactionReference,
                    'Excess payment credited to advance from receipt ' . $payment->receipt_number,
                    'received'
                );
            }
        }

        return [
            'allocated_total' => $allocatedTotal,
            'excess_to_advance' => $excessToAdvance,
        ];
    }

    protected function undoPaymentImpact(Payment $locked, int $userId, string $reason, bool $deleteAllocations = false): void
    {
        $allocations = PaymentAllocation::where('payment_id', $locked->id)->get();
        $touchedBills = [];

        foreach ($allocations as $alloc) {
            if ($alloc->bill_item_id) {
                $item = BillItem::where('id', $alloc->bill_item_id)->lockForUpdate()->first();
                if ($item) {
                    $item->update([
                        'paid_amount' => max(0.0, round((float) $item->paid_amount - (float) $alloc->amount, 2)),
                    ]);
                }
            }
            $touchedBills[$alloc->monthly_bill_id] = true;
        }

        if ($deleteAllocations) {
            PaymentAllocation::where('payment_id', $locked->id)->delete();
        }

        foreach (array_keys($touchedBills) as $billId) {
            $this->recalculateBillPaidTotals((int) $billId);
        }

        $advanceCredits = $locked->tenant->advanceTransactions()
            ->where('payment_id', $locked->id)
            ->where('direction', 'credit')
            ->sum('amount');

        if ($advanceCredits > 0) {
            $currentAdv = $this->advanceService->getBalance($locked->tenant_id);
            if ($currentAdv + 0.001 < $advanceCredits) {
                throw new DomainException('Cannot modify/reverse payment because credited advance has already been adjusted or refunded.');
            }

            if ($deleteAllocations) {
                $locked->tenant->advanceTransactions()->where('payment_id', $locked->id)->delete();
            } else {
                $this->advanceService->refundAdvance(
                    $locked->tenant,
                    (float) $advanceCredits,
                    now()->toDateString(),
                    $userId,
                    $locked->tenancy_id,
                    'reversal',
                    $locked->receipt_number,
                    'Reversal of advance credit from ' . $locked->receipt_number . ': ' . $reason
                );
            }
        }
    }

    /**
     * Reverse a payment via an auditable reversal entry (never hard-delete).
     */
    public function reversePayment(Payment $payment, string $reason, int $userId): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $userId) {
            $locked = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_reversed) {
                throw new DomainException('This payment has already been reversed.');
            }

            if ($locked->reversal_of_id !== null) {
                throw new DomainException('Cannot reverse a reversal entry.');
            }

            $locked->update(['is_reversed' => true]);
            $this->undoPaymentImpact($locked, $userId, $reason, false);

            $reversal = Payment::create([
                'owner_id' => $locked->owner_id,
                'property_id' => $locked->property_id,
                'room_id' => $locked->room_id,
                'tenant_id' => $locked->tenant_id,
                'tenancy_id' => $locked->tenancy_id,
                'monthly_bill_id' => $locked->monthly_bill_id,
                'receipt_number' => 'REV-' . $locked->receipt_number,
                'billing_month' => $locked->billing_month,
                'billing_year' => $locked->billing_year,
                'payment_date' => now()->toDateString(),
                'amount' => -1 * (float) $locked->amount,
                'category' => $locked->category,
                'payment_mode' => $locked->payment_mode,
                'transaction_reference' => $locked->transaction_reference,
                'remarks' => 'Reversal: ' . $reason,
                'is_reversed' => true,
                'reversal_of_id' => $locked->id,
                'recorded_by' => $userId,
            ]);

            $this->auditService->log('payment.reversed', Payment::class, $locked->id, null, $reversal->toArray(), $reason, $locked->owner_id);

            return $reversal;
        });
    }

    public function recalculateBillPaidTotals(int $billId): MonthlyBill
    {
        $bill = MonthlyBill::where('id', $billId)->lockForUpdate()->firstOrFail();

        $rentPaid = (float) PaymentAllocation::where('monthly_bill_id', $bill->id)
            ->where('component', 'rent')
            ->whereHas('payment', function ($q) {
                $q->where('is_reversed', false);
            })
            ->sum('amount');

        $elecPaid = (float) PaymentAllocation::where('monthly_bill_id', $bill->id)
            ->where('component', 'electricity')
            ->whereHas('payment', function ($q) {
                $q->where('is_reversed', false);
            })
            ->sum('amount');

        $otherPaid = (float) PaymentAllocation::where('monthly_bill_id', $bill->id)
            ->where('component', 'other')
            ->whereHas('payment', function ($q) {
                $q->where('is_reversed', false);
            })
            ->sum('amount');

        $totalPaid = round($rentPaid + $elecPaid + $otherPaid, 2);
        $ownNetCharges = max(0.0, round(
            (float) $bill->rent_amount
            + (float) $bill->electricity_amount
            + (float) $bill->other_charges
            - (float) $bill->advance_adjusted
            - (float) $bill->credits_amount,
            2
        ));

        $remaining = max(0.0, round($ownNetCharges - $totalPaid, 2));

        $status = $bill->status;
        if (!in_array($bill->status, ['draft', 'cancelled'], true)) {
            if ($remaining <= 0.0) {
                $status = 'paid';
            } elseif ($totalPaid > 0.0 || (float) $bill->advance_adjusted > 0.0) {
                $status = 'partially_paid';
            } else {
                $status = 'finalized';
            }
        }

        $bill->update([
            'rent_paid' => round($rentPaid, 2),
            'electricity_paid' => round($elecPaid, 2),
            'other_paid' => round($otherPaid, 2),
            'total_paid' => $totalPaid,
            'remaining_balance' => $remaining,
            'status' => $status,
        ]);

        return $bill->fresh();
    }

    protected function getCandidateBills(int $tenantId, ?int $tenancyId, ?MonthlyBill $targetBill)
    {
        $query = MonthlyBill::where('tenant_id', $tenantId)
            ->whereIn('status', ['finalized', 'partially_paid'])
            ->where('remaining_balance', '>', 0);

        if ($tenancyId !== null) {
            $query->where('tenancy_id', $tenancyId);
        }

        $bills = $query->orderBy('billing_year')->orderBy('billing_month')->orderBy('id')->get();

        if ($targetBill && $bills->contains('id', $targetBill->id)) {
            $older = $bills->filter(function ($b) use ($targetBill) {
                return ((int) $b->billing_year < (int) $targetBill->billing_year)
                    || ((int) $b->billing_year === (int) $targetBill->billing_year && (int) $b->billing_month < (int) $targetBill->billing_month);
            });
            $rest = $bills->filter(function ($b) use ($targetBill) {
                return (int) $b->id === (int) $targetBill->id;
            });
            return $older->concat($rest)->values();
        }

        return $bills;
    }

    protected function allowedItemTypesForCategory(string $category): array
    {
        if ($category === 'rent') {
            return ['rent'];
        }
        if ($category === 'electricity') {
            return ['electricity'];
        }
        if ($category === 'other') {
            return ['other_charge', 'debit'];
        }

        return ['rent', 'electricity', 'other_charge', 'debit'];
    }

    protected function mapItemTypeToComponent(string $itemType): string
    {
        if ($itemType === 'rent') {
            return 'rent';
        }
        if ($itemType === 'electricity') {
            return 'electricity';
        }

        return 'other';
    }
}
