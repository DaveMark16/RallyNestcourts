<x-customer-layout :title="__('Join open play')" :back="route('join-open-play')">
    @php($fee = (float) $session->fee)
    @php($down = \App\Models\Booking::downPaymentFor($fee))

    <form method="POST" action="{{ route('open-play.join.store', $session) }}" class="rn-form">
        @csrf

        <label class="rn-field">Full name
            <input type="text" name="name" value="{{ old('name') }}" maxlength="100" placeholder="Juan Dela Cruz" required>
        </label>
        @error('name') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Mobile number
            <input type="tel" name="mobile" value="{{ old('mobile') }}" maxlength="20" placeholder="09XX XXX XXXX" required>
        </label>
        @error('mobile') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Email (optional)
            <input type="email" name="email" value="{{ old('email') }}" maxlength="150" placeholder="you@email.com">
        </label>
        @error('email') <div class="rn-err">{{ $message }}</div> @enderror

        <div class="rn-card">
            <h3>Open play</h3>
            <div class="rn-kv"><span>Date</span><span>{{ $session->session_date->format('D, j M Y') }}</span></div>
            <div class="rn-kv"><span>Time</span><span>{{ hour_label($session->start_hour) }} to {{ hour_label($session->start_hour + $session->hours) }}</span></div>
            <div class="rn-kv"><span>Court</span><span>{{ $session->courts->pluck('name')->join(', ') }}</span></div>
            <div class="rn-kv"><span>Fee per player</span><span>₱{{ number_format($fee, 2) }}</span></div>
            <div class="rn-kv"><span>Down payment now (50%, non-refundable)</span><span>₱{{ number_format($down, 2) }}</span></div>
        </div>

        <button type="submit" class="rn-btn primary full" id="rn-pay">Pay ₱{{ number_format($down, 2) }} down payment</button>
        <p class="rn-note">You pay 50% now to save your place and the other 50% at the counter when you check in.</p>

        @include('customer.partials.terms-dialog', ['down' => $down, 'balance' => $fee - $down])
    </form>
</x-customer-layout>
