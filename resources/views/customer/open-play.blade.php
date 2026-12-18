<x-customer-layout :title="__('Open play')" :back="route('home')">
    <p class="rn-lead">
        Drop-in doubles. Join online with a 50% down payment, or pay ₱{{ number_format((float) $setting->open_play_fee) }}
        per player at the counter. Check in when you arrive and the queue puts you into games in turn.
    </p>

    @forelse ($sessions as $session)
        <div class="rn-card">
            <div class="rn-kv">
                <span>{{ $session->session_date->format('D, j M Y') }}</span>
                <span class="rn-badge">Open</span>
            </div>
            <div class="rn-kv">
                <span>Time</span>
                <span>{{ hour_label($session->start_hour) }} to {{ hour_label($session->start_hour + $session->hours) }}</span>
            </div>
            <div class="rn-kv">
                <span>Court</span>
                <span>{{ $session->courts->pluck('name')->join(', ') }}</span>
            </div>
            <div class="rn-kv">
                <span>Fee per player</span>
                <span>₱{{ number_format((float) $session->fee, 2) }}</span>
            </div>
            <a class="rn-btn primary full" href="{{ route('open-play.join', $session) }}">Join this session</a>
        </div>
    @empty
        <div class="rn-card">
            <h3>No open play session right now</h3>
            <p class="rn-note">Check again later, or book a court for your group.</p>
        </div>
    @endforelse

    <div class="rn-stack">
        <a class="rn-btn full" href="{{ route('booking.slots') }}">Book a court</a>
        <a class="rn-btn full" href="{{ route('home') }}">Back to home</a>
    </div>
</x-customer-layout>
