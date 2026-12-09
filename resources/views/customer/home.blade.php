@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
    $count = $courts->count();
    $words = ['One', 'Two', 'Three', 'Four'][$count - 1] ?? $count;
@endphp

<x-customer-layout :title="__('RallyNest Courts')">
    <img class="rn-home-logo" src="{{ asset('images/rallynest-mark.jpg') }}" alt="RallyNest Courts">

    <p class="rn-lead">
        {{ $words }} pickleball {{ $count === 1 ? 'court' : 'courts' }} in Baguio District, Davao City.
        Open daily, {{ $hourLabel($setting->open_hour) }} to {{ $hourLabel($setting->close_hour) }}.
    </p>

    <div class="rn-stack">
        <a class="rn-btn primary full" href="{{ route('booking.slots') }}">Book a court</a>
        <a class="rn-btn full" href="{{ route('booking.find') }}">Find my booking</a>
        <a class="rn-btn full" href="{{ route('policy') }}">Booking and rain policy</a>
    </div>

    <div class="rn-court-pic">
        <svg viewBox="0 0 352 176" role="img" aria-label="Top view of a pickleball court">
            <rect width="352" height="176" fill="#557c14" />
            <rect x="26" y="24" width="300" height="128" fill="#69981b" />
            <rect x="128" y="24" width="96" height="128" fill="#051537" />
            <g fill="none" stroke="#fff" stroke-width="2">
                <rect x="26" y="24" width="300" height="128" />
                <path d="M128 24v128M224 24v128M26 88h102M224 88h102" />
            </g>
            <path d="M176 16v144" stroke="#eef1f6" stroke-width="3" />
            <circle cx="176" cy="16" r="4" fill="#eef1f6" />
            <circle cx="176" cy="160" r="4" fill="#eef1f6" />
        </svg>
        <p>{{ $words }} {{ $count === 1 ? 'court' : 'courts' }} · Baguio District, Davao City</p>
    </div>

    <div class="rn-card">
        <h3>How booking works</h3>
        <p class="rn-note">1&nbsp;&nbsp;Pick a date and an open time slot</p>
        <p class="rn-note">2&nbsp;&nbsp;Enter your name, mobile and email</p>
        <p class="rn-note">3&nbsp;&nbsp;Confirm your booking and show the reference at the counter</p>
    </div>

    <div class="rn-card soft">
        <h3>Good to know</h3>
        <p class="rn-note">Walk-ins pay at the counter if a court is open.</p>
        <p class="rn-note">Rained out? We move your booking to the nearest free time.</p>
        <p class="rn-note">Your time ends at the booked end time, so the next players can start.</p>
    </div>

    <div class="rn-foot">
        <span>Facebook · Messenger</span>
        <span>₱{{ number_format((float) $setting->court_rate) }} per court-hour</span>
    </div>
</x-customer-layout>
