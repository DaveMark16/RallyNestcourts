@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
    $style = [
        'owner' => 'You can change the rates, the courts and the staff accounts.',
        'manager' => 'You can see every booking, report and setting of the business.',
        'onsite_manager' => 'You handle the courts, the walk-in customers and the stock today.',
    ][$user->role] ?? '';
@endphp

<x-staff-layout :title="__('Dashboard')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Dashboard</h1>
            <p class="rn-sub">Welcome, {{ $user->name }}. {{ $style }}</p>
        </div>
        <span class="rn-badge green live">{{ now()->format('D, j M Y') }}</span>
    </div>

    <div class="rn-cards">
        <div class="rn-card">
            <span class="rn-label">Courts</span>
            <span class="rn-value">{{ $courts->count() }}</span>
            <span class="rn-note">{{ $courts->pluck('name')->join(', ') }}</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Rate per hour</span>
            <span class="rn-value">₱{{ number_format((float) $setting->court_rate) }}</span>
            <span class="rn-note">Open play ₱{{ number_format((float) $setting->open_play_fee) }} per player</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Open hours</span>
            <span class="rn-value">{{ $hourLabel($setting->open_hour) }}</span>
            <span class="rn-note">Closes {{ $hourLabel($setting->close_hour) }}</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Reschedule fee</span>
            <span class="rn-value">₱{{ number_format((float) $setting->reschedule_fee) }}</span>
            <span class="rn-note">Charged when a booking moves</span>
        </div>
    </div>

    <div class="rn-row">
        <div class="rn-card">
            <h3>Today</h3>
            <p class="rn-note">
                @if ($todayBookings === 0)
                    No bookings yet today.
                @else
                    {{ $todayBookings }} {{ $todayBookings === 1 ? 'booking' : 'bookings' }} today.
                @endif
            </p>
            <div class="rn-kv">
                <span>Courts open</span>
                <span>{{ $courts->count() }} of {{ $courts->count() }}</span>
            </div>
            <div class="rn-kv">
                <span>First hour</span>
                <span>{{ $hourLabel($setting->open_hour) }}</span>
            </div>
            <div class="rn-kv">
                <span>Last hour</span>
                <span>{{ $hourLabel($setting->close_hour) }}</span>
            </div>
        </div>

        <div class="rn-card">
            <h3>Business</h3>
            <div class="rn-kv">
                <span>Name</span>
                <span>RallyNest Courts</span>
            </div>
            <div class="rn-kv">
                <span>Where</span>
                <span>Baguio District, Davao City</span>
            </div>
            <div class="rn-kv">
                <span>Staff accounts</span>
                <span>{{ $staffCount }}</span>
            </div>
            <div class="rn-kv">
                <span>Motto</span>
                <span>Play, Rally, Connect</span>
            </div>
        </div>
    </div>
</x-staff-layout>
