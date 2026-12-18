@php
    $method = match ($booking->payment_method) {
        'gcash' => 'GCash',
        'card' => 'card',
        'bank_transfer' => 'Bank transfer',
        'paymaya' => 'Maya',
        'qrph' => 'QR Ph',
        'credit_card' => 'card',
        default => 'online payment',
    };
@endphp

<x-customer-layout :title="__('Booked')">
    <div class="rn-done rn-no-print" aria-hidden="true"></div>
    <h1 class="rn-hero rn-center rn-no-print">You're booked</h1>
    <p class="rn-note rn-center rn-no-print">Show this reference at the counter when you arrive.</p>

    @if ($booking->invoiceNo())
        {{-- Only on paper: the page header and buttons are hidden when printing. --}}
        <div class="rn-print-only rn-print-head">
            <img src="{{ asset('images/rallynest-mark.jpg') }}" alt="">
            <div>
                <b>{{ $setting->registered_name ?: 'RallyNest Courts' }}</b>
                <span>Invoice {{ $booking->invoiceNo() }} · {{ $booking->paid_at?->format('j M Y, g:i A') }}</span>
            </div>
        </div>
    @endif
    @php($received = (float) $group->sum(fn ($one) => $one->amountReceived()))
    @php($balance = (float) $group->sum(fn ($one) => $one->balanceDue()))

    <div class="rn-card">
        <div class="rn-kv">
            <span class="rn-ref">{{ $booking->reference }}</span>
            <span class="rn-badge green">{{ $booking->status === 'paid' ? ($balance > 0 ? 'Down payment paid' : 'Paid') : ucfirst($booking->status) }}</span>
        </div>
        <div class="rn-kv">
            <span>Date</span>
            <span>{{ $booking->booking_date->format('D, j M Y') }}</span>
        </div>
        @foreach ($group as $one)
            <div class="rn-kv">
                <span><x-court-mark />{{ $one->court?->name }}</span>
                <span>{{ hour_label($one->start_hour) }} to {{ hour_label($one->endsAtHour()) }}</span>
            </div>
        @endforeach
        <div class="rn-kv">
            <span>Total</span>
            <span>₱{{ number_format((float) $group->sum('amount'), 2) }}</span>
        </div>
        <div class="rn-kv">
            <span>{{ $group->first()->down_payment !== null ? 'Down payment paid' : 'Paid' }}</span>
            <span>₱{{ number_format((float) $group->sum(fn ($one) => $one->down_payment ?? $one->amount), 2) }} via {{ $method }}</span>
        </div>
        @if ($balance > 0)
            <div class="rn-kv">
                <span>Balance due at the counter</span>
                <span>₱{{ number_format($balance, 2) }}</span>
            </div>
        @endif
        @if ($booking->invoiceNo())
            <div class="rn-kv">
                <span>Invoice no.</span>
                <span>{{ $booking->invoiceNo() }} · {{ $booking->paid_at?->format('j M Y') }}</span>
            </div>
            <div class="rn-kv">
                <span>Sold to</span>
                <span>{{ $booking->customer_name }}{{ $booking->buyer_tin ? ' · TIN '.$booking->buyer_tin : '' }}</span>
            </div>
            @if ($booking->buyer_address)
                <div class="rn-kv"><span>Address</span><span>{{ $booking->buyer_address }}</span></div>
            @endif
            <x-bir-lines :setting="$setting" :total="$group->sum(fn ($one) => $one->down_payment ?? $one->amount)" />
        @endif
    </div>

    <div class="rn-stack rn-no-print">
        @if ($booking->invoiceNo())
            <button type="button" class="rn-btn full" onclick="window.print()">Print or save invoice</button>
        @endif
        <a class="rn-btn full" href="{{ route('booking.find') }}">Find my booking</a>
        <a class="rn-btn full" href="{{ route('home') }}">Back to home</a>
    </div>

    @if ($booking->customer_email && $booking->invoiceNo())
        <p class="rn-note rn-center rn-no-print">The invoice was emailed to {{ $booking->customer_email }}.</p>
    @endif
</x-customer-layout>
