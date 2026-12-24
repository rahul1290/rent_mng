<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $payment->receipt_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; }
        .box { border: 1px solid #cbd5e1; border-radius: 8px; padding: 20px; }
        .header { border-bottom: 2px solid #4f46e5; padding-bottom: 10px; margin-bottom: 16px; }
        .title { font-size: 20px; font-weight: bold; color: #4f46e5; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #e2e8f0; padding: 8px; text-align: left; }
        th { background: #f8fafc; }
        .right { text-align: right; }
        .amount-banner { margin-top: 16px; padding: 12px; background: #eef2ff; border-left: 4px solid #4f46e5; font-size: 15px; }
    </style>
</head>
<body>
    <div class="box">
        <div class="header">
            <div class="title">Rental Manager – Payment Receipt</div>
            <div>Receipt No: <strong>{{ $payment->receipt_number }}</strong> | Date: {{ $payment->payment_date ? $payment->payment_date->format('d M Y') : '-' }}</div>
        </div>

        <table>
            <tr><th>Tenant</th><td>{{ $payment->tenant ? $payment->tenant->full_name : '-' }} ({{ $payment->tenant ? $payment->tenant->mobile : '' }})</td></tr>
            <tr><th>Property &amp; Room</th><td>{{ $payment->property ? $payment->property->name : '-' }} — Room {{ $payment->room ? $payment->room->room_number : '-' }}</td></tr>
            <tr><th>Category</th><td>{{ ucfirst($payment->category) }}</td></tr>
            <tr><th>Payment Mode</th><td>{{ strtoupper(str_replace('_', ' ', $payment->payment_mode)) }} {{ $payment->transaction_reference ? '(' . $payment->transaction_reference . ')' : '' }}</td></tr>
            @if($payment->monthlyBill)
                <tr><th>Applied Bill</th><td>{{ $payment->monthlyBill->bill_number }}</td></tr>
            @endif
        </table>

        @if($payment->allocations->isNotEmpty())
            <h4 style="margin-top: 16px; margin-bottom: 6px;">Payment Component Allocations</h4>
            <table>
                <thead>
                    <tr>
                        <th>Component</th>
                        <th class="right">Allocated Amount (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payment->allocations as $alloc)
                        <tr>
                            <td>{{ ucfirst(str_replace('_', ' ', $alloc->component)) }}</td>
                            <td class="right">₹{{ number_format((float) $alloc->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="amount-banner">
            <strong>Total Received:</strong> ₹{{ number_format((float) $payment->amount, 2) }}
        </div>

        @if($payment->remarks)
            <p style="margin-top: 12px;"><strong>Remarks:</strong> {{ $payment->remarks }}</p>
        @endif
    </div>
</body>
</html>
