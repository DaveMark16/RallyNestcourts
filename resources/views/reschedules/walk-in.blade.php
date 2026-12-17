<x-staff-layout :title="__('Walk-in reschedule')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Walk-in reschedule</h1>
            <p class="rn-sub">Customer is at the counter and wants to move a booking</p>
        </div>
    </div>

    @error('slot')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-steps3">
        {{-- 1. Find the booking --}}
        <div class="rn-card">
            <h3>1&nbsp;&nbsp;Find booking</h3>

            <form method="GET" action="{{ route('walkin-reschedule.index') }}" class="rn-form">
                <label class="rn-field">Booking reference
                    <input type="text" name="reference" maxlength="20" value="{{ $reference }}" placeholder="RN-1042" required>
                </label>
                <button type="submit" class="rn-btn primary block">Find</button>
            </form>

            @if ($lookupError)
                <div class="rn-err">{{ $lookupError }}</div>
            @endif

            @if ($sample && strcasecmp($sample, $reference) !== 0)
                <p class="rn-note">
                    Try <a href="{{ route('walkin-reschedule.index', ['reference' => $sample]) }}">{{ $sample }}</a>
                </p>
            @endif
        </div>

        {{-- 2. Pick the new time --}}
        <div class="rn-card">
            <h3>2&nbsp;&nbsp;Pick a new slot</h3>

            @if (! $booking)
                <p class="rn-note">Find a booking first.</p>
            @else
                <div class="rn-dates">
                    @foreach ($days as $day)
                        <a class="rn-date {{ $day->isSameDay($date) ? 'on' : '' }}"
                           href="{{ route('walkin-reschedule.index', ['reference' => $reference, 'date' => $day->toDateString()]) }}">
                            <small>{{ $day->format('D') }}</small>
                            <b>{{ $day->format('j') }}</b>
                        </a>
                    @endforeach
                </div>

                @if ($slotError)
                    <div class="rn-err">{{ $slotError }}</div>
                @endif

                <table class="rn-grid">
                    <thead>
                        <tr>
                            <th>Time</th>
                            @foreach ($courts as $court)
                                <th><x-court-mark />{{ $court->name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($hours as $hour)
                            <tr>
                                <th>{{ hour_label($hour) }}</th>
                                @foreach ($courts as $court)
                                    @php
                                        $cell = $grid[$court->id][$hour];
                                        $isCurrent = $cell['state'] === 'booked'
                                            && $cell['booking']
                                            && $cell['booking']->id === $booking->id;
                                        $isSelected = $selected
                                            && $selected['court_id'] === $court->id
                                            && $hour >= $selected['hour']
                                            && $hour < $selected['hour'] + $booking->hours;
                                    @endphp
                                    <td>
                                        @if ($isSelected)
                                            <span class="rn-slot selected">Selected</span>
                                        @elseif ($isCurrent)
                                            <span class="rn-slot current">Current booking</span>
                                        @elseif ($cell['state'] === 'free')
                                            <a class="rn-slot free"
                                               href="{{ route('walkin-reschedule.index', ['reference' => $reference, 'date' => $date->toDateString(), 'court' => $court->id, 'start' => $hour]) }}">Free</a>
                                        @elseif ($cell['state'] === 'booked')
                                            <span class="rn-slot booked">{{ $cell['booking']->customer_name }}</span>
                                        @elseif ($cell['state'] === 'openplay')
                                            <span class="rn-slot openplay">Open play</span>
                                        @elseif ($cell['state'] === 'blocked')
                                            <span class="rn-slot blocked">Blocked</span>
                                        @else
                                            <span class="rn-slot past">Past</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        {{-- 3. Fee and confirm --}}
        <div class="rn-card">
            <h3>3&nbsp;&nbsp;Fee and confirm</h3>

            @if (! $booking)
                <p class="rn-note">Pick a new slot to see the fee.</p>
            @else
                <div class="rn-kv">
                    <span>Reference</span>
                    <span>{{ $booking->reference }}</span>
                </div>
                <div class="rn-kv">
                    <span>Customer</span>
                    <span>{{ $booking->customer_name }}</span>
                </div>
                <div class="rn-kv">
                    <span>Current</span>
                    <span>
                        {{ $booking->booking_date->format('D, j M') }} · {{ hour_label($booking->start_hour) }}
                        · {{ $booking->court?->name }}
                    </span>
                </div>

                @if (! $selected)
                    <p class="rn-note">Pick a new slot to see the fee.</p>
                @else
                    <div class="rn-kv">
                        <span>New</span>
                        <span>
                            {{ $date->format('D, j M') }} · {{ hour_label($selected['hour']) }}
                            · {{ $courts->firstWhere('id', $selected['court_id'])?->name }}
                        </span>
                    </div>
                    <div class="rn-kv">
                        <span>Reschedule fee</span>
                        <span><b>₱{{ number_format($fee, 2) }}</b></span>
                    </div>

                    <p class="rn-note">
                        The booking moves now. The ₱{{ number_format($fee, 2) }} fee goes to the POS cart,
                        so collect it at the counter.
                    </p>

                    <form method="POST" action="{{ route('walkin-reschedule.send') }}" class="rn-form">
                        @csrf
                        <input type="hidden" name="reference" value="{{ $booking->reference }}">
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                        <input type="hidden" name="court_id" value="{{ $selected['court_id'] }}">
                        <input type="hidden" name="start_hour" value="{{ $selected['hour'] }}">

                        <button type="submit" class="rn-btn primary block">
                            Move and charge ₱{{ number_format($fee, 2) }}
                        </button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</x-staff-layout>
