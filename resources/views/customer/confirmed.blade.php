@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
@endphp

<x-customer-layout :title="__('Booked')">
    <div class="rn-steps">
        <span class="done">1 Choose a slot</span>
        <span class="done">2 Your details</span>
        <span class="on">3 Booked</span>
    </div>

    <div class="rn-done" aria-hidden="true"></div>
    <h1 class="rn-hero rn-center">You're booked</h1>
    <p class="rn-note rn-center">Show this reference at the counter when you arrive.</p>

    <div class="rn-card">
        <div class="rn-kv">
            <span class="rn-ref">{{ $booking->reference }}</span>
            <span class="rn-badge green">{{ $booking->status === 'paid' ? 'Paid' : ucfirst($booking->status) }}</span>
        </div>
        <div class="rn-kv">
            <span>Date</span>
            <span>{{ $booking->booking_date->format('D, j M Y') }}</span>
        </div>
        <div class="rn-kv">
            <span>Court</span>
            <span>{{ $booking->court?->name }}</span>
        </div>
        <div class="rn-kv">
            <span>Time</span>
            <span>{{ $hourLabel($booking->start_hour) }} to {{ $hourLabel($booking->start_hour + $booking->hours) }}</span>
        </div>
        <div class="rn-kv">
            <span>Total</span>
            <span>₱{{ number_format((float) $booking->amount, 2) }}</span>
        </div>
    </div>

    <div class="rn-stack">
        <a class="rn-btn full" href="{{ route('booking.find') }}">Find my booking</a>
        <a class="rn-btn full" href="{{ route('home') }}">Back to home</a>
    </div>

    @if ($booking->customer_email)
        <p class="rn-note rn-center">A copy was sent to {{ $booking->customer_email }}.</p>
    @endif
</x-customer-layout>
