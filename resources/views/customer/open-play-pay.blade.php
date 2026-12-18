<x-customer-layout :title="__('Payment')">
    <h1 class="rn-hero rn-center">Payment</h1>
    <p class="rn-note rn-center">Pay the 50% down payment now. The balance is paid at the counter.</p>

    <div class="rn-card">
        <div class="rn-kv"><span>Reference</span><span class="rn-ref">{{ $player->reference }}</span></div>
        <div class="rn-kv"><span>Open play</span><span>{{ $player->session->session_date->format('D j M') }} · {{ hour_label($player->session->start_hour) }}</span></div>
        <div class="rn-kv"><span>Fee</span><span>₱{{ number_format((float) $player->amount, 2) }}</span></div>
        <div class="rn-kv"><span>Down payment now (non-refundable)</span><span>₱{{ number_format($down, 2) }}</span></div>
        <div class="rn-kv"><span>Balance at the counter</span><span>₱{{ number_format((float) $player->amount - $down, 2) }}</span></div>
    </div>

    @error('payment') <div class="rn-err">{{ $message }}</div> @enderror

    @if (! $live)
        <p class="rn-note rn-center">If you already paid on Xendit, we are waiting for their confirmation. Refresh this page in a moment.</p>
    @endif

    @if ($xendit)
        <form method="POST" action="{{ route('open-play.join.checkout', $player->reference) }}" class="rn-form">
            @csrf
            <button type="submit" class="rn-btn primary full">Pay ₱{{ number_format($down, 2) }} online (GCash, Maya, card, QR Ph)</button>
        </form>
    @elseif ($simulated)
        <form method="POST" action="{{ route('open-play.join.gcash', $player->reference) }}" class="rn-form">
            @csrf
            <label class="rn-field">GCash number
                <input type="tel" name="gcash_number" value="{{ old('gcash_number') }}" maxlength="20" placeholder="09XX XXX XXXX" required>
            </label>
            @error('gcash_number') <div class="rn-err">{{ $message }}</div> @enderror
            <button type="submit" class="rn-btn primary full">Pay ₱{{ number_format($down, 2) }} with GCash</button>
        </form>
    @else
        <p class="rn-note rn-center">Online payment is not available yet. Please pay at the counter.</p>
    @endif
</x-customer-layout>
