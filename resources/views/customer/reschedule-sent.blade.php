@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
@endphp

<x-customer-layout :title="__('Request sent')" :back="route('home')">
    <div class="rn-done" aria-hidden="true"></div>
    <h1 class="rn-hero rn-center">Request sent</h1>
    <p class="rn-note rn-center">We will call or message you at {{ $booking->customer_mobile }}.</p>

    <div class="rn-card">
        <div class="rn-kv">
            <span class="rn-ref">{{ $booking->reference }}</span>
            <span class="rn-badge">Waiting</span>
        </div>
        <div class="rn-kv">
            <span>Booking now</span>
            <span>{{ $booking->booking_date->format('D, j M Y') }} · {{ $hourLabel($booking->start_hour) }}</span>
        </div>
        <div class="rn-kv">
            <span>Asked for</span>
            <span>{{ $reschedule->requested_date->format('D, j M Y') }} · {{ $hourLabel($reschedule->requested_start_hour) }}</span>
        </div>
        <div class="rn-kv">
            <span>Reason</span>
            <span>{{ \App\Models\RescheduleRequest::reasonLabel($reschedule->reason) }}</span>
        </div>
    </div>

    <p class="rn-note rn-center">
        If we approve it, a ₱{{ number_format($fee, 2) }} reschedule fee is charged at the counter.
        Your booking stays where it is until we decide.
    </p>

    <div class="rn-stack">
        <a class="rn-btn full" href="{{ route('booking.find') }}">Find my booking</a>
        <a class="rn-btn full" href="{{ route('home') }}">Back to home</a>
    </div>
</x-customer-layout>
