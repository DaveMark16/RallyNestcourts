@props(['setting', 'total', 'rowClass' => 'rn-kv'])
{{-- What BIR RR 7-2024 asks an invoice to show besides the items: the VAT
     split (or the non-VAT notice) and the seller's registered details. --}}
@php($vat = $setting->vatBreakdown((float) $total))
@if ($vat)
    <div class="{{ $rowClass }}"><span>VATable sales</span><span>₱{{ number_format($vat['vatable'], 2) }}</span></div>
    <div class="{{ $rowClass }}"><span>VAT (12%)</span><span>₱{{ number_format($vat['vat'], 2) }}</span></div>
@endif
<div class="rn-note rn-bir">
    @if ($setting->registered_name && $setting->tin)
        <b>{{ $setting->registered_name }}</b><br>
        {{ $setting->vat_registered ? 'VAT Reg.' : 'Non-VAT Reg.' }} TIN {{ $setting->tin }}<br>
        @if ($setting->business_address) {{ $setting->business_address }}<br> @endif
        @if ($setting->invoice_permit) {{ $setting->invoice_permit }}<br> @endif
        @unless ($setting->vat_registered)
            THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX.
        @endunless
    @else
        Not a BIR invoice yet: the owner has not entered the business's TIN and registered name in Settings.
    @endif
</div>
