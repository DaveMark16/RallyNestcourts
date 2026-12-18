<x-customer-layout :title="__('Your details')" :back="route('booking.slots', ['date' => $date->toDateString(), 'slots' => $slots])">
    <div class="rn-steps">
        <span class="done">1 Slot</span>
        <span class="on">2 Details</span>
        <span>3 Pay</span>
    </div>

    @error('slot')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('booking.store') }}" class="rn-form">
        @csrf
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <input type="hidden" name="slots" value="{{ $slots }}">

        <label class="rn-field">Full name
            <input type="text" name="name" value="{{ old('name') }}" maxlength="100" placeholder="Juan Dela Cruz" required>
        </label>
        @error('name') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Mobile number
            <input type="tel" name="mobile" value="{{ old('mobile') }}" maxlength="20" placeholder="09XX XXX XXXX" required>
        </label>
        @error('mobile') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Email (we send your invoice here)
            <input type="email" name="email" value="{{ old('email') }}" maxlength="150" placeholder="you@email.com">
        </label>
        @error('email') <div class="rn-err">{{ $message }}</div> @enderror

        <details class="rn-field" @if (old('buyer_tin') || $errors->has('buyer_tin') || $errors->has('buyer_address')) open @endif>
            <summary>Need an invoice for your business? (optional)</summary>
            <label class="rn-field">Business TIN
                <input type="text" name="buyer_tin" value="{{ old('buyer_tin') }}" maxlength="20" placeholder="000-000-000-00000">
            </label>
            @error('buyer_tin') <div class="rn-err">{{ $message }}</div> @enderror
            <label class="rn-field">Registered business address
                <input type="text" name="buyer_address" value="{{ old('buyer_address') }}" maxlength="255">
            </label>
            @error('buyer_address') <div class="rn-err">{{ $message }}</div> @enderror
        </details>

        <div class="rn-card">
            <h3>Booking summary</h3>
            <div class="rn-kv">
                <span>Date</span>
                <span>{{ $date->format('D, j M Y') }}</span>
            </div>
            @foreach ($runs as $run)
                <div class="rn-kv">
                    <span><x-court-mark />{{ $run['court']->name }}</span>
                    <span>{{ hour_label($run['start_hour']) }} to {{ hour_label($run['start_hour'] + $run['hours']) }}</span>
                </div>
            @endforeach
            <div class="rn-kv">
                <span>Rate</span>
                <span>{{ $hours }} hr × ₱{{ number_format((float) $setting->court_rate) }}</span>
            </div>
            <div class="rn-kv">
                <span>Total</span>
                <span>₱{{ number_format($total, 2) }}</span>
            </div>
            <div class="rn-kv">
                <span>Down payment now (50%, non-refundable)</span>
                <span>₱{{ number_format(\App\Models\Booking::downPaymentFor($total), 2) }}</span>
            </div>
        </div>

        @php($down = \App\Models\Booking::downPaymentFor($total))
        <button type="submit" class="rn-btn primary full" id="rn-pay">Pay ₱{{ number_format($down, 2) }} down payment</button>

        <p class="rn-note">
            You pay 50% now to confirm your slot and the other 50% at the counter. You will see the booking terms before you pay.
        </p>

        @include('customer.partials.terms-dialog', ['down' => $down, 'balance' => $total - $down])
    </form>

</x-customer-layout>
