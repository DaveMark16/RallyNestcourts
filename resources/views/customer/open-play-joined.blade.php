<x-customer-layout :title="__('Joined')">
    <div class="rn-done" aria-hidden="true"></div>
    <h1 class="rn-hero rn-center">You're in</h1>
    <p class="rn-note rn-center">Show this reference at the counter, pay the balance and check in.</p>

    <div class="rn-card">
        <div class="rn-kv">
            <span class="rn-ref">{{ $player->reference }}</span>
            <span class="rn-badge green">{{ $player->status === 'paid' ? 'Checked in' : 'Down payment paid' }}</span>
        </div>
        <div class="rn-kv"><span>Name</span><span>{{ $player->name }}</span></div>
        <div class="rn-kv"><span>Open play</span><span>{{ $player->session->session_date->format('D, j M Y') }} · {{ hour_label($player->session->start_hour) }} to {{ hour_label($player->session->start_hour + $player->session->hours) }}</span></div>
        <div class="rn-kv"><span>Down payment paid</span><span>₱{{ number_format((float) $player->down_payment, 2) }}</span></div>
        @if ($player->balanceDue() > 0)
            <div class="rn-kv"><span>Balance due at the counter</span><span>₱{{ number_format($player->balanceDue(), 2) }}</span></div>
        @endif
    </div>

    <div class="rn-stack">
        <a class="rn-btn full" href="{{ route('join-open-play') }}">Back to open play</a>
        <a class="rn-btn full" href="{{ route('home') }}">Back to home</a>
    </div>
</x-customer-layout>
