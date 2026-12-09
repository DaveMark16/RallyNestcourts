@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
    $endHour = $startHour + $hours;
@endphp

<x-customer-layout :title="__('Your details')" :back="route('booking.slots', ['date' => $date->toDateString(), 'court' => $court->id, 'hour' => $startHour])">
    <div class="rn-steps">
        <span class="done">1 Choose a slot</span>
        <span class="on">2 Your details</span>
        <span>3 Booked</span>
    </div>

    @error('slot')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('booking.store') }}" class="rn-form">
        @csrf
        <input type="hidden" name="court_id" value="{{ $court->id }}">
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <input type="hidden" name="start_hour" value="{{ $startHour }}">
        <input type="hidden" name="hours" value="{{ $hours }}">

        <label class="rn-field">Full name
            <input type="text" name="name" value="{{ old('name') }}" maxlength="100" placeholder="Juan Dela Cruz" required>
        </label>
        @error('name') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Mobile number
            <input type="tel" name="mobile" value="{{ old('mobile') }}" maxlength="20" placeholder="09XX XXX XXXX" required>
        </label>
        @error('mobile') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Email (for confirmation and notices)
            <input type="email" name="email" value="{{ old('email') }}" maxlength="150" placeholder="you@email.com">
        </label>
        @error('email') <div class="rn-err">{{ $message }}</div> @enderror

        <div class="rn-card">
            <h3>Booking summary</h3>
            <div class="rn-kv">
                <span>Date</span>
                <span>{{ $date->format('D, j M Y') }}</span>
            </div>
            <div class="rn-kv">
                <span>Court</span>
                <span>{{ $court->name }}</span>
            </div>
            <div class="rn-kv">
                <span>Time</span>
                <span>{{ $hourLabel($startHour) }} to {{ $hourLabel($endHour) }}</span>
            </div>
            <div class="rn-kv">
                <span>Rate</span>
                <span>{{ $hours }} {{ $hours === 1 ? 'hour' : 'hours' }} × ₱{{ number_format((float) $setting->court_rate) }}</span>
            </div>
            <div class="rn-kv">
                <span>Total</span>
                <span>₱{{ number_format($total, 2) }}</span>
            </div>
        </div>

        <label class="rn-check">
            <input type="checkbox" name="agree" value="1" @checked(old('agree'))>
            <span>I agree to the <a href="{{ route('policy') }}" target="_blank">booking and rain policy</a>.</span>
        </label>
        @error('agree') <div class="rn-err">{{ $message }}</div> @enderror

        <button type="submit" class="rn-btn primary full">Confirm booking</button>

        <p class="rn-note">
            Online payment is not connected yet, so your booking is confirmed right away.
            Show the reference at the counter when you arrive.
        </p>
    </form>
</x-customer-layout>
