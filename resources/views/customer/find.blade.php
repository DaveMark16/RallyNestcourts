@php
    $labels = ['pending' => 'Waiting', 'paid' => 'Paid', 'completed' => 'Done', 'cancelled' => 'Cancelled', 'no_show' => 'No show'];
@endphp

<x-customer-layout :title="__('Find my booking')" :back="route('home')">
    <p class="rn-lead">Enter the reference from your confirmation and the mobile number you booked with.</p>

    <form method="POST" action="{{ route('booking.find.result') }}" class="rn-form">
        @csrf

        <label class="rn-field">Reference
            <input type="text" name="reference" value="{{ old('reference', $reference ?? '') }}" maxlength="20" placeholder="RN-0001" required>
        </label>
        @error('reference') <div class="rn-err">{{ $message }}</div> @enderror

        <label class="rn-field">Mobile number
            <input type="tel" name="mobile" value="{{ old('mobile', $mobile ?? '') }}" maxlength="20" placeholder="09XX XXX XXXX" required>
        </label>
        @error('mobile') <div class="rn-err">{{ $message }}</div> @enderror

        <button type="submit" class="rn-btn primary full">Find booking</button>
    </form>

    @if ($searched)
        @if ($booking)
            <div class="rn-card">
                <div class="rn-kv">
                    <span class="rn-ref">{{ $booking->reference }}</span>
                    <span class="rn-badge green">{{ $labels[$booking->status] ?? ucfirst($booking->status) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Name</span>
                    <span>{{ $booking->customer_name }}</span>
                </div>
                <div class="rn-kv">
                    <span>Date</span>
                    <span>{{ $booking->booking_date->format('D, j M Y') }}</span>
                </div>
                <div class="rn-kv">
                    <span>Court</span>
                    <span>{{ $booking->court?->name }}</span>
                </div>
                <div class="rn-kv">
                    <span>Time</span>
                    <span>{{ hour_label($booking->start_hour) }} to {{ hour_label($booking->start_hour + $booking->hours) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Total</span>
                    <span>₱{{ number_format((float) $booking->amount, 2) }}</span>
                </div>
                @if ($booking->balanceDue() > 0)
                    <div class="rn-kv">
                        <span>Balance due at the counter</span>
                        <span>₱{{ number_format($booking->balanceDue(), 2) }}</span>
                    </div>
                @endif
            </div>

            @php $others = $booking->group()->load('court')->reject(fn ($one) => $one->is($booking)); @endphp
            @if ($others->isNotEmpty())
                <div class="rn-card">
                    <h3>Booked and paid together</h3>
                    @foreach ($others as $one)
                        <div class="rn-kv">
                            <span>{{ $one->court?->name }} · {{ hour_label($one->start_hour) }} to {{ hour_label($one->endsAtHour()) }}</span>
                            <span>{{ $labels[$one->status] ?? ucfirst($one->status) }}</span>
                        </div>
                    @endforeach
                    <p class="rn-note">A move request below moves only {{ $booking->court?->name }} at {{ hour_label($booking->start_hour) }}. Ask at the counter to move the others.</p>
                </div>
            @endif

            @if (in_array($booking->status, ['paid', 'pending'], true) && $booking->booking_date->gte(today()))
                <div class="rn-card">
                    <h3>Move this booking</h3>
                    <p class="rn-note">
                        Send a request to the counter. If the owner approves it, a ₱{{ number_format((float) $setting->reschedule_fee, 2) }} reschedule fee is charged at the desk.
                    </p>

                    @error('reference')
                        <div class="rn-err">{{ $message }}</div>
                    @enderror
                    @error('start_hour')
                        <div class="rn-err">{{ $message }}</div>
                    @enderror
                    @error('date')
                        <div class="rn-err">{{ $message }}</div>
                    @enderror

                    <form method="POST" action="{{ route('booking.reschedule') }}" class="rn-form">
                        @csrf
                        <input type="hidden" name="reference" value="{{ $booking->reference }}">
                        <input type="hidden" name="mobile" value="{{ $booking->customer_mobile }}">

                        <label class="rn-field">Reason
                            <select name="reason">
                                @foreach (\App\Models\RescheduleRequest::reasons() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="rn-field">New date
                            <input type="date" name="date" value="{{ old('date', $booking->booking_date->toDateString()) }}" min="{{ today()->toDateString() }}" required>
                        </label>

                        <label class="rn-field">New start time
                            <select name="start_hour">
                                @for ($hour = $setting->open_hour; $hour < $setting->close_hour; $hour++)
                                    <option value="{{ $hour }}" @selected((int) old('start_hour', $booking->start_hour) === $hour)>
                                        {{ hour_label($hour) }}
                                    </option>
                                @endfor
                            </select>
                        </label>

                        <label class="rn-field">Note (optional)
                            <input type="text" name="note" maxlength="500" value="{{ old('note') }}" placeholder="Rain stopped play">
                        </label>

                        <button type="submit" class="rn-btn primary full">Send request</button>
                    </form>
                </div>
            @endif
        @else
            <div class="rn-err">No booking matches that reference and mobile number.</div>
        @endif

    @endif
</x-customer-layout>
