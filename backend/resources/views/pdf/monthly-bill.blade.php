<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $bill->bill_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; }
        .header { border-bottom: 2px solid #4f46e5; padding-bottom: 10px; margin-bottom: 16px; }
        .title { font-size: 20px; font-weight: bold; color: #4f46e5; }
        .meta { width: 100%; margin-bottom: 16px; border-collapse: collapse; }
        .meta td { padding: 4px 0; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.items th, table.items td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; }
        table.items th { background: #f1f5f9; color: #334155; }
        .right { text-align: right !important; }
        .totals { margin-top: 16px; width: 50%; margin-left: auto; border-collapse: collapse; }
        .totals td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; }
        .totals .grand { font-weight: bold; font-size: 14px; color: #4f46e5; border-top: 2px solid #4f46e5; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Rental Manager – Monthly Rent &amp; Electricity Bill</div>
        <div>{{ $bill->property ? $bill->property->name : 'Property' }} | Bill No: <strong>{{ $bill->bill_number }}</strong></div>
    </div>

    <table class="meta">
        <tr>
            <td><strong>Tenant:</strong> {{ $bill->tenant ? $bill->tenant->full_name : '-' }}</td>
            <td class="right"><strong>Billing Period:</strong> {{ date('F Y', mktime(0, 0, 0, $bill->billing_month, 1, $bill->billing_year)) }}</td>
        </tr>
        <tr>
            <td><strong>Room No:</strong> {{ $bill->room ? $bill->room->room_number : '-' }}</td>
            <td class="right"><strong>Status:</strong> {{ strtoupper(str_replace('_', ' ', $bill->status)) }}</td>
        </tr>
        <tr>
            <td><strong>Mobile:</strong> {{ $bill->tenant ? $bill->tenant->mobile : '-' }}</td>
            <td class="right"><strong>Generated:</strong> {{ $bill->generated_at ? $bill->generated_at->format('d M Y') : '-' }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Qty / Units</th>
                <th class="right">Rate</th>
                <th class="right">Amount (₹)</th>
                <th class="right">Paid (₹)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($bill->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ number_format((float) $item->quantity, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->unit_rate, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->amount, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->paid_amount, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($bill->electricity_previous_reading !== null)
        <p style="margin-top: 10px;">
            <strong>Meter Reading:</strong> Previous {{ number_format((float) $bill->electricity_previous_reading, 2) }} →
            Current {{ number_format((float) $bill->electricity_current_reading, 2) }}
            ({{ number_format((float) $bill->electricity_units, 2) }} units @ ₹{{ number_format((float) $bill->electricity_rate, 2) }}/unit)
        </p>
    @endif

    <table class="totals">
        <tr><td>Rent + Electricity + Other</td><td class="right">₹{{ number_format((float) ($bill->rent_amount + $bill->electricity_amount + $bill->other_charges), 2) }}</td></tr>
        <tr><td>Previous Outstanding</td><td class="right">₹{{ number_format((float) $bill->previous_outstanding, 2) }}</td></tr>
        <tr><td>Advance Adjusted</td><td class="right">- ₹{{ number_format((float) $bill->advance_adjusted, 2) }}</td></tr>
        <tr><td>Credits / Waivers</td><td class="right">- ₹{{ number_format((float) $bill->credits_amount, 2) }}</td></tr>
        <tr><td>Total Paid</td><td class="right">₹{{ number_format((float) $bill->total_paid, 2) }}</td></tr>
        <tr class="grand"><td>Remaining Balance</td><td class="right">₹{{ number_format((float) $bill->remaining_balance, 2) }}</td></tr>
    </table>
</body>
</html>
