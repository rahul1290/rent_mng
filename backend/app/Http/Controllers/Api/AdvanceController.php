<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdvanceTransaction;
use App\Models\MonthlyBill;
use App\Models\Tenant;
use App\Services\AdvanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdvanceController extends Controller
{
    /**
     * @var AdvanceService
     */
    protected $advanceService;

    public function __construct(AdvanceService $advanceService)
    {
        $this->advanceService = $advanceService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $tenants = Tenant::where('owner_id', $ownerId)
            ->with(['activeTenancy.room:id,room_number'])
            ->orderBy('full_name')
            ->get()
            ->map(function ($tenant) {
                $balance = $this->advanceService->getBalance($tenant->id);
                return [
                    'tenant_id' => $tenant->id,
                    'full_name' => $tenant->full_name,
                    'mobile' => $tenant->mobile,
                    'current_room' => $tenant->activeTenancy && $tenant->activeTenancy->room
                        ? $tenant->activeTenancy->room->room_number
                        : null,
                    'advance_balance' => $balance,
                ];
            })
            ->values();

        $recentTransactions = AdvanceTransaction::where('owner_id', $ownerId)
            ->with(['tenant:id,full_name,mobile', 'monthlyBill:id,bill_number'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return $this->successResponse([
            'total_advance_balance' => round((float) $tenants->sum('advance_balance'), 2),
            'tenants' => $tenants,
            'recent_transactions' => $recentTransactions,
        ], 'Advance balances retrieved.');
    }

    public function tenantBalance(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);

        return $this->successResponse([
            'tenant_id' => $tenant->id,
            'full_name' => $tenant->full_name,
            'advance_balance' => $this->advanceService->getBalance($tenant->id),
        ], 'Tenant advance balance retrieved.');
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);
        $transactions = $tenant->advanceTransactions()
            ->with(['monthlyBill:id,bill_number,billing_month,billing_year', 'payment:id,receipt_number'])
            ->orderByDesc('id')
            ->get();

        return $this->successResponse([
            'tenant_id' => $tenant->id,
            'full_name' => $tenant->full_name,
            'current_balance' => $this->advanceService->getBalance($tenant->id),
            'transactions' => $transactions,
        ], 'Advance transaction history retrieved.');
    }

    public function adjust(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'tenant_id' => 'required|integer|exists:tenants,id',
            'monthly_bill_id' => 'required|integer|exists:monthly_bills,id',
            'amount' => 'required|numeric|gt:0',
            'transaction_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:500',
        ]);

        $tenant = Tenant::where('owner_id', $ownerId)->findOrFail($validated['tenant_id']);
        $bill = MonthlyBill::where('owner_id', $ownerId)->findOrFail($validated['monthly_bill_id']);

        $tx = $this->advanceService->adjustAgainstBill(
            $tenant,
            $bill,
            (float) $validated['amount'],
            $validated['transaction_date'] ?? now()->toDateString(),
            $ownerId,
            $validated['remarks'] ?? null
        );

        return $this->successResponse([
            'transaction' => $tx,
            'advance_balance' => $this->advanceService->getBalance($tenant->id),
            'bill' => $bill->fresh(['items']),
        ], 'Advance adjusted against bill successfully.', 201);
    }

    public function refund(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'tenant_id' => 'required|integer|exists:tenants,id',
            'tenancy_id' => 'nullable|integer|exists:tenancies,id',
            'amount' => 'required|numeric|gt:0',
            'transaction_date' => 'nullable|date',
            'payment_mode' => 'nullable|in:cash,upi,bank_transfer,other',
            'reference' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500',
        ]);

        $tenant = Tenant::where('owner_id', $ownerId)->findOrFail($validated['tenant_id']);

        $tx = $this->advanceService->refundAdvance(
            $tenant,
            (float) $validated['amount'],
            $validated['transaction_date'] ?? now()->toDateString(),
            $ownerId,
            $validated['tenancy_id'] ?? null,
            $validated['payment_mode'] ?? 'cash',
            $validated['reference'] ?? null,
            $validated['remarks'] ?? null
        );

        return $this->successResponse([
            'transaction' => $tx,
            'advance_balance' => $this->advanceService->getBalance($tenant->id),
        ], 'Advance refunded successfully.', 201);
    }
}
