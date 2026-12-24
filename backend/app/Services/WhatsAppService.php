<?php

namespace App\Services;

use App\Models\MonthlyBill;
use App\Models\Notification;
use App\Models\Payment;
use Carbon\Carbon;

class WhatsAppService
{
    /**
     * @var AdvanceService
     */
    protected $advanceService;

    public function __construct(AdvanceService $advanceService)
    {
        $this->advanceService = $advanceService;
    }

    /**
     * Build a click-to-chat WhatsApp link for a payment confirmation.
     */
    public function preparePaymentConfirmation(Payment $payment, int $ownerId): array
    {
        $payment->loadMissing(['tenant', 'room', 'allocations', 'monthlyBill']);
        $tenant = $payment->tenant;
        $room = $payment->room;
        $currency = config('rental.currency_symbol', '₹');

        $rentPaid = (float) $payment->allocations->where('component', 'rent')->sum('amount');
        $elecPaid = (float) $payment->allocations->where('component', 'electricity')->sum('amount');
        $bill = $payment->monthlyBill;

        $remainingDue = $bill ? (float) $bill->remaining_balance : (float) MonthlyBill::where('tenant_id', $tenant->id)
            ->whereIn('status', ['finalized', 'partially_paid'])
            ->sum('remaining_balance');
        $advanceBalance = $this->advanceService->getBalance($tenant->id);

        $monthLabel = ($payment->billing_month && $payment->billing_year)
            ? Carbon::create($payment->billing_year, $payment->billing_month, 1)->format('F Y')
            : Carbon::parse($payment->payment_date)->format('F Y');

        $lines = [
            'Hello ' . $tenant->full_name . ',',
            '',
            'Your payment has been received successfully.',
            '',
            'Receipt No: ' . $payment->receipt_number,
            'Room Number: ' . ($room ? $room->room_number : '-'),
            'Billing Month: ' . $monthLabel,
            'Rent Paid: ' . $currency . number_format($rentPaid, 0),
            'Electricity Paid: ' . $currency . number_format($elecPaid, 0),
            'Total Paid: ' . $currency . number_format((float) $payment->amount, 0),
            'Remaining Due: ' . $currency . number_format($remainingDue, 0),
            'Advance Balance: ' . $currency . number_format($advanceBalance, 0),
            '',
            'Thank you.',
            'Rental Manager.',
        ];

        $message = implode("\n", $lines);
        $url = $this->buildClickToChatUrl($tenant->mobile, $message);

        $type = $remainingDue > 0 ? 'partial_payment' : ($payment->category === 'advance' ? 'advance_confirmation' : 'payment_confirmation');

        Notification::create([
            'owner_id' => $ownerId,
            'tenant_id' => $tenant->id,
            'channel' => 'whatsapp_link',
            'notification_type' => $type,
            'recipient' => $tenant->mobile,
            'message_body' => $message,
            'action_url' => $url,
            'status' => 'prepared',
            'metadata' => ['payment_id' => $payment->id],
            'sent_at' => now(),
        ]);

        return [
            'channel' => 'click_to_chat',
            'delivery_note' => 'Click-to-chat opens WhatsApp with a pre-filled message for owner review before sending.',
            'phone' => $this->normalizePhone($tenant->mobile),
            'message' => $message,
            'whatsapp_url' => $url,
            'cloud_api_ready' => (bool) config('rental.whatsapp_cloud.enabled', false),
        ];
    }

    /**
     * Build a click-to-chat WhatsApp link for a bill or pending payment reminder.
     */
    public function prepareBillReminder(MonthlyBill $bill, string $reminderType, int $ownerId): array
    {
        $bill->loadMissing(['tenant', 'room']);
        $tenant = $bill->tenant;
        $room = $bill->room;
        $currency = config('rental.currency_symbol', '₹');
        $monthLabel = Carbon::create($bill->billing_year, $bill->billing_month, 1)->format('F Y');

        $lines = [
            'Hello ' . $tenant->full_name . ',',
            '',
            'This is a reminder for your ' . $monthLabel . ' rental dues.',
            '',
            'Room Number: ' . ($room ? $room->room_number : '-'),
            'Monthly Rent: ' . $currency . number_format((float) $bill->rent_amount, 0),
            'Electricity Charges: ' . $currency . number_format((float) $bill->electricity_amount, 0) . ' (' . $bill->electricity_units . ' units)',
            'Previous Outstanding: ' . $currency . number_format((float) $bill->previous_outstanding, 0),
            'Advance Adjusted: ' . $currency . number_format((float) $bill->advance_adjusted, 0),
            'Remaining Due: ' . $currency . number_format((float) $bill->remaining_balance, 0),
            '',
            'Please arrange payment at your earliest convenience.',
            'Thank you.',
            'Rental Manager.',
        ];

        $message = implode("\n", $lines);
        $url = $this->buildClickToChatUrl($tenant->mobile, $message);

        Notification::create([
            'owner_id' => $ownerId,
            'tenant_id' => $tenant->id,
            'channel' => 'whatsapp_link',
            'notification_type' => $reminderType,
            'recipient' => $tenant->mobile,
            'message_body' => $message,
            'action_url' => $url,
            'status' => 'prepared',
            'metadata' => ['bill_id' => $bill->id],
            'sent_at' => now(),
        ]);

        return [
            'channel' => 'click_to_chat',
            'delivery_note' => 'Click-to-chat opens WhatsApp with a pre-filled message for owner review before sending.',
            'phone' => $this->normalizePhone($tenant->mobile),
            'message' => $message,
            'whatsapp_url' => $url,
            'cloud_api_ready' => (bool) config('rental.whatsapp_cloud.enabled', false),
        ];
    }

    protected function buildClickToChatUrl(string $mobile, string $message): string
    {
        $digits = $this->normalizePhone($mobile);
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($message);
    }

    protected function normalizePhone(string $mobile): string
    {
        $digits = preg_replace('/\D/', '', $mobile);
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }
        return $digits;
    }
}
