<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonthlyBill;
use App\Services\BillingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillController extends Controller
{
    /**
     * @var BillingService
     */
    protected $billingService;

    public function __construct(BillingService $billingService)
    {
        $this->billingService = $billingService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $query = MonthlyBill::where('owner_id', $ownerId)
            ->with(['property:id,name', 'room:id,room_number,floor_number', 'tenant:id,full_name,mobile', 'items']);

        if ($request->filled('month')) {
            $query->where('billing_month', (int) $request->input('month'));
        }
        if ($request->filled('year')) {
            $query->where('billing_year', (int) $request->input('year'));
        }
        if ($request->filled('room_id')) {
            $query->where('room_id', (int) $request->input('room_id'));
        }
        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (int) $request->input('tenant_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $bills = $query->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->orderBy('room_id')
            ->get();

        return $this->successResponse($bills, 'Monthly bills retrieved.');
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000|max:2100',
            'property_id' => 'nullable|integer|exists:properties,id',
            'room_ids' => 'nullable|array',
            'room_ids.*' => 'integer|exists:rooms,id',
            'auto_apply_advance' => 'nullable|boolean',
        ]);

        $preview = $this->billingService->previewBills(
            $request->user()->id,
            (int) $validated['month'],
            (int) $validated['year'],
            isset($validated['property_id']) ? (int) $validated['property_id'] : null,
            $validated['room_ids'] ?? [],
            (bool) ($validated['auto_apply_advance'] ?? true)
        );

        return $this->successResponse($preview, 'Bill preview calculated.');
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000|max:2100',
            'property_id' => 'nullable|integer|exists:properties,id',
            'room_ids' => 'nullable|array',
            'room_ids.*' => 'integer|exists:rooms,id',
            'finalize' => 'nullable|boolean',
            'auto_apply_advance' => 'nullable|boolean',
            'other_charges_by_room' => 'nullable|array',
            'notes' => 'nullable|string|max:1000',
        ]);

        $bills = $this->billingService->generateBills(
            $request->user()->id,
            (int) $validated['month'],
            (int) $validated['year'],
            isset($validated['property_id']) ? (int) $validated['property_id'] : null,
            $validated['room_ids'] ?? [],
            (bool) ($validated['finalize'] ?? true),
            (bool) ($validated['auto_apply_advance'] ?? true),
            $validated['other_charges_by_room'] ?? [],
            $validated['notes'] ?? null
        );

        return $this->successResponse($bills, count($bills) . ' monthly bill(s) generated successfully.', 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $bill = MonthlyBill::where('owner_id', $request->user()->id)
            ->with(['property', 'room', 'tenant', 'tenancy', 'items', 'allocations.payment', 'adjustments'])
            ->findOrFail($id);

        return $this->successResponse($bill, 'Bill retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $bill = MonthlyBill::where('owner_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'rent_amount' => 'sometimes|numeric|min:0',
            'electricity_amount' => 'sometimes|numeric|min:0',
            'other_charges' => 'sometimes|numeric|min:0',
            'previous_outstanding' => 'sometimes|numeric|min:0',
            'electricity_units' => 'sometimes|numeric|min:0',
            'electricity_rate' => 'sometimes|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $updated = $this->billingService->updateDraftBill($bill, $validated, $request->user()->id);

        return $this->successResponse($updated, 'Bill updated successfully.');
    }

    public function finalize(Request $request, int $id): JsonResponse
    {
        $bill = MonthlyBill::where('owner_id', $request->user()->id)->findOrFail($id);
        $autoApply = (bool) $request->input('auto_apply_advance', true);
        $finalized = $this->billingService->finalizeBill($bill, $request->user()->id, $autoApply);

        return $this->successResponse($finalized, 'Bill finalized successfully.');
    }

    public function addAdjustment(Request $request, int $id): JsonResponse
    {
        $bill = MonthlyBill::where('owner_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'adjustment_type' => 'required|in:credit,debit,waiver,correction',
            'component' => 'required|in:rent,electricity,other',
            'amount' => 'required|numeric|gt:0',
            'reason' => 'required|string|max:500',
        ]);

        $adjustment = $this->billingService->addAdjustment($bill, $validated, $request->user()->id);

        return $this->successResponse([
            'adjustment' => $adjustment,
            'bill' => $bill->fresh(['items', 'adjustments']),
        ], 'Bill adjustment recorded successfully.', 201);
    }

    public function downloadPdf(Request $request, int $id)
    {
        $bill = MonthlyBill::where('owner_id', $request->user()->id)
            ->with(['property', 'room', 'tenant', 'items', 'adjustments'])
            ->findOrFail($id);

        $pdf = Pdf::loadView('pdf.monthly-bill', ['bill' => $bill]);
        return $pdf->download($bill->bill_number . '.pdf');
    }
}
