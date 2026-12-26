<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\WhatsAppService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    /**
     * @var PaymentService
     */
    protected $paymentService;

    /**
     * @var WhatsAppService
     */
    protected $whatsAppService;

    public function __construct(PaymentService $paymentService, WhatsAppService $whatsAppService)
    {
        $this->paymentService = $paymentService;
        $this->whatsAppService = $whatsAppService;
    }

    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $query = Payment::where('owner_id', $ownerId)
            ->with([
                'room:id,room_number,floor_number',
                'tenant:id,full_name,mobile',
                'monthlyBill:id,bill_number,billing_month,billing_year,remaining_balance',
                'allocations',
            ]);

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (int) $request->input('tenant_id'));
        }
        if ($request->filled('room_id')) {
            $query->where('room_id', (int) $request->input('room_id'));
        }
        if ($request->filled('month')) {
            $query->where('billing_month', (int) $request->input('month'));
        }
        if ($request->filled('year')) {
            $query->where('billing_year', (int) $request->input('year'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }
        if ($request->filled('payment_mode')) {
            $query->where('payment_mode', $request->input('payment_mode'));
        }
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('payment_date', [$request->input('from_date'), $request->input('to_date')]);
        }
        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('receipt_number', 'like', $term)
                    ->orWhere('transaction_reference', 'like', $term)
                    ->orWhereHas('tenant', function ($tq) use ($term) {
                        $tq->where('full_name', 'like', $term)->orWhere('mobile', 'like', $term);
                    })
                    ->orWhereHas('room', function ($rq) use ($term) {
                        $rq->where('room_number', 'like', $term);
                    });
            });
        }

        $payments = $query->orderByDesc('payment_date')->orderByDesc('id')->get();

        return $this->successResponse($payments, 'Payments retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;

        $validated = $request->validate([
            'tenant_id' => 'required|integer|exists:tenants,id',
            'room_id' => 'nullable|integer|exists:rooms,id',
            'tenancy_id' => 'nullable|integer|exists:tenancies,id',
            'monthly_bill_id' => 'nullable|integer|exists:monthly_bills,id',
            'billing_month' => 'nullable|integer|min:1|max:12',
            'billing_year' => 'nullable|integer|min:2000|max:2100',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|gt:0',
            'category' => 'required|in:rent,electricity,both,advance,other',
            'payment_mode' => 'required|in:cash,upi,bank_transfer,other',
            'transaction_reference' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $result = $this->paymentService->recordPayment($validated, $ownerId);
        $whatsapp = $this->whatsAppService->preparePaymentConfirmation($result['payment'], $ownerId);

        $result['whatsapp'] = $whatsapp;

        return $this->successResponse($result, 'Payment recorded successfully.', 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;

        $payment = Payment::where('owner_id', $ownerId)
            ->with(['property', 'room', 'tenant', 'tenancy', 'monthlyBill', 'allocations'])
            ->findOrFail($id);

        $whatsapp = $this->whatsAppService->preparePaymentConfirmation($payment, $ownerId);

        return $this->successResponse([
            'payment' => $payment,
            'whatsapp' => $whatsapp,
        ], 'Payment details retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $payment = Payment::where('owner_id', $ownerId)->findOrFail($id);

        $validated = $request->validate([
            'monthly_bill_id' => 'nullable|integer|exists:monthly_bills,id',
            'billing_month' => 'nullable|integer|min:1|max:12',
            'billing_year' => 'nullable|integer|min:2000|max:2100',
            'payment_date' => 'sometimes|required|date',
            'amount' => 'sometimes|required|numeric|gt:0',
            'category' => 'sometimes|required|in:rent,electricity,both,advance,other',
            'payment_mode' => 'sometimes|required|in:cash,upi,bank_transfer,other',
            'transaction_reference' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $result = $this->paymentService->updatePayment($payment, $validated, $ownerId);
        $result['whatsapp'] = $this->whatsAppService->preparePaymentConfirmation($result['payment'], $ownerId);

        return $this->successResponse($result, 'Payment updated successfully.');
    }

    public function reverse(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $payment = Payment::where('owner_id', $ownerId)->findOrFail($id);

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $reversal = $this->paymentService->reversePayment($payment, $validated['reason'], $ownerId);

        return $this->successResponse($reversal, 'Payment reversed successfully.');
    }

    public function receiptPdf(Request $request, int $id)
    {
        $payment = Payment::where('owner_id', $request->user()->id)
            ->with(['property', 'room', 'tenant', 'monthlyBill', 'allocations'])
            ->findOrFail($id);

        $pdf = Pdf::loadView('pdf.payment-receipt', ['payment' => $payment]);
        return $pdf->download($payment->receipt_number . '.pdf');
    }
}
