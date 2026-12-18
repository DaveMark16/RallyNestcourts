@php($td = 'padding:6px 0;border-bottom:1px solid #eee;')
@php($num = 'padding:6px 0 6px 12px;border-bottom:1px solid #eee;white-space:nowrap;')
@php($method = ['gcash' => 'GCash', 'paymaya' => 'Maya', 'qrph' => 'QR Ph'][$booking->payment_method] ?? ucwords(str_replace('_', ' ', (string) $booking->payment_method)))
<div style="font-family:Arial,sans-serif;color:#222;max-width:520px;margin:0 auto;font-size:14px;">
    <h2 style="margin:0 0 4px;">Invoice {{ $booking->invoiceNo() }}</h2>
    <p style="margin:0 0 16px;color:#666;">{{ $booking->paid_at?->format('j M Y, g:i A') }} · booking {{ $booking->reference }}</p>

    <p style="margin:0 0 16px;">
        Sold to: <b>{{ $booking->customer_name }}</b>
        @if ($booking->buyer_tin)<br>TIN {{ $booking->buyer_tin }}@endif
        @if ($booking->buyer_address)<br>{{ $booking->buyer_address }}@endif
    </p>

    <table style="width:100%;border-collapse:collapse;">
        <tr><th align="left" style="{{ $td }}">Description</th><th align="right" style="{{ $num }}">Qty</th><th align="right" style="{{ $num }}">Unit</th><th align="right" style="{{ $num }}">Amount</th></tr>
        @foreach ($group as $one)
            <tr>
                <td style="{{ $td }}">Court rental, {{ $one->court?->name }}, {{ $one->booking_date->format('D j M') }} {{ hour_label($one->start_hour) }} to {{ hour_label($one->endsAtHour()) }}</td>
                <td align="right" style="{{ $num }}">{{ $one->hours }} hr</td>
                <td align="right" style="{{ $num }}">₱{{ number_format((float) $one->amount / max(1, $one->hours), 2) }}</td>
                <td align="right" style="{{ $num }}">₱{{ number_format((float) $one->amount, 2) }}</td>
            </tr>
        @endforeach
        @if ($balance > 0)
            <tr><td colspan="3" style="{{ $td }}">Less balance to pay at the counter</td><td align="right" style="{{ $num }}">−₱{{ number_format($balance, 2) }}</td></tr>
        @endif
        @if ($vat)
            <tr><td colspan="3" style="{{ $td }}">VATable sales</td><td align="right" style="{{ $num }}">₱{{ number_format($vat['vatable'], 2) }}</td></tr>
            <tr><td colspan="3" style="{{ $td }}">VAT (12%)</td><td align="right" style="{{ $num }}">₱{{ number_format($vat['vat'], 2) }}</td></tr>
        @endif
        <tr><td colspan="3" style="padding:8px 0;"><b>{{ $balance > 0 ? 'Down payment paid (50%, non-refundable)' : 'Total paid' }}</b> via {{ $method }}</td><td align="right" style="padding:8px 0;"><b>₱{{ number_format($total, 2) }}</b></td></tr>
    </table>

    <p style="margin:16px 0 0;font-size:12px;color:#666;line-height:1.5;">
        @if ($setting->registered_name && $setting->tin)
            <b>{{ $setting->registered_name }}</b><br>
            {{ $setting->vat_registered ? 'VAT Reg.' : 'Non-VAT Reg.' }} TIN {{ $setting->tin }}<br>
            @if ($setting->business_address){{ $setting->business_address }}<br>@endif
            @if ($setting->invoice_permit){{ $setting->invoice_permit }}<br>@endif
            @unless ($setting->vat_registered)THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX.@endunless
        @else
            Not a BIR invoice yet: the business's TIN and registered name are not set.
        @endif
    </p>

    @if ($balance > 0)
        <p style="margin:16px 0 0;">Please pay the balance of <b>₱{{ number_format($balance, 2) }}</b> at the counter before you play. The down payment is non-refundable.</p>
    @endif
    <p style="margin:16px 0 0;">Show your booking reference <b>{{ $booking->reference }}</b> at the counter when you arrive.</p>
</div>
