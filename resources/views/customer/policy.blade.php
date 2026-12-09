@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
@endphp

<x-customer-layout :title="__('Booking and rain policy')" :back="route('home')">
    <div class="rn-card">
        <h3>Booking</h3>
        <ul class="rn-pol">
            <li>Online bookings are up to 4 hours on one court, at ₱{{ number_format((float) $setting->court_rate) }} per court-hour.</li>
            <li>Show your booking reference at the counter when you arrive.</li>
            <li>Your time ends at the booked end time, so the next players can start.</li>
            <li>To change the time, send a request from "Find my booking". The owner reviews it and charges a ₱{{ number_format((float) $setting->reschedule_fee, 2) }} fee when it is approved.</li>
        </ul>
    </div>

    <div class="rn-card">
        <h3>Rain</h3>
        <ul class="rn-pol">
            <li>If rain stops play, we move your booking to the nearest free time and tell you the new schedule. The ₱{{ number_format((float) $setting->reschedule_fee, 2) }} reschedule fee applies.</li>
            <li>If the new time does not work for you, tell us and we will find another one.</li>
        </ul>
    </div>

    <div class="rn-card">
        <h3>Walk-ins</h3>
        <ul class="rn-pol">
            <li>Walk-ins pay at the counter, in cash or by e-wallet, if a court is open.</li>
            <li>Online and walk-in bookings share one schedule, so a slot is never sold twice.</li>
        </ul>
    </div>

    <div class="rn-card">
        <h3>Cancellations and refunds</h3>
        <ul class="rn-pol">
            <li>Message us on Facebook or Messenger. Refund rules are still being confirmed.</li>
        </ul>
    </div>

    <p class="rn-note">Courts are open daily, {{ $hourLabel($setting->open_hour) }} to {{ $hourLabel($setting->close_hour) }}.</p>
</x-customer-layout>
