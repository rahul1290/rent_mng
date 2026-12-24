<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonthlyBill;
use App\Models\Notification;
use App\Models\Payment;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppController extends Controller
{
    /**
     * @var WhatsAppService
     */
    protected $whatsAppService;

    public function __construct(WhatsAppService $whatsAppService)
    {
        $this->whatsAppService = $whatsAppService;
    }

    public function paymentConfirmation(Request $request, int $paymentId): JsonResponse
    {
        $ownerId = $request->user()->id;
        $payment = Payment::where('owner_id', $ownerId)->findOrFail($paymentId);

        $payload = $this->whatsAppService->preparePaymentConfirmation($payment, $ownerId);

        return $this->successResponse($payload, 'WhatsApp payment confirmation prepared.');
    }

    public function billReminder(Request $request, int $billId): JsonResponse
    {
        $ownerId = $request->user()->id;
        $bill = MonthlyBill::where('owner_id', $ownerId)->findOrFail($billId);
        $type = $request->input('type', 'pending_reminder');

        $payload = $this->whatsAppService->prepareBillReminder($bill, $type, $ownerId);

        return $this->successResponse($payload, 'WhatsApp reminder prepared.');
    }

    public function notifications(Request $request): JsonResponse
    {
        $notifications = Notification::where('owner_id', $request->user()->id)
            ->with('tenant:id,full_name,mobile')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return $this->successResponse($notifications, 'Notification log retrieved.');
    }
}
