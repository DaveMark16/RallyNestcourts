@php
    $selectedCourt = $selected ? $courts->firstWhere('id', $selected['court_id']) : null;
    $selectedRange = $selected ? range($selected['hour'], $selected['hour'] + $picked - 1) : [];
@endphp

<x-customer-layout :title="__('Choose a slot')" :back="route('home')">
    <div class="rn-steps">
        <span class="on">1 Slot</span>
        <span>2 Details</span>
        <span>3 Pay</span>
    </div>

    @error('slot')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <p class="rn-month">{{ $date->format('F Y') }}</p>

    <div class="rn-dates">
        @foreach ($days as $day)
            <a class="rn-date {{ $day->isSameDay($date) ? 'on' : '' }}"
               href="{{ route('booking.slots', ['date' => $day->toDateString()]) }}">
                <small>{{ $day->isToday() ? 'Today' : $day->format('D') }}</small>
                <b>{{ $day->format('j') }}</b>
            </a>
        @endforeach
    </div>

    <div class="rn-legend">
        <span class="rn-badge">Available</span>
        <span class="rn-badge">Booked</span>
        <span class="rn-badge green">Your pick</span>
    </div>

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
                        @php $cell = $grid[$court->id][$hour]; @endphp
                        <td>
                            @if ($selected && $selected['court_id'] === $court->id && in_array($hour, $selectedRange, true))
                                <span class="rn-slot sel">Selected</span>
                            @elseif ($cell['state'] === 'free')
                                @php
                                    // Tap the next hour of the same court to keep the pick going.
                                    $extend = $selected
                                        && $selected['court_id'] === $court->id
                                        && $hour === $selected['hour'] + $picked
                                        && $picked < $maxHours;
                                    $nextHours = $extend ? $picked + 1 : 1;
                                @endphp
                                <a class="rn-slot free"
                                   href="{{ route('booking.slots', ['date' => $date->toDateString(), 'court' => $court->id, 'hour' => $hour, 'hours' => $nextHours]) }}">Available</a>
                            @elseif ($cell['state'] === 'booked')
                                <span class="rn-slot booked">Booked</span>
                            @elseif ($cell['state'] === 'openplay')
                                <span class="rn-slot openplay">Open play</span>
                            @elseif ($cell['state'] === 'blocked')
                                <span class="rn-slot blocked">Unavailable</span>
                            @else
                                <span class="rn-slot past">Past</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="rn-pick">
        @if ($selected)
            <div class="rn-kv">
                <span>{{ $selectedCourt?->name }} · {{ hour_label($selected['hour']) }} to {{ hour_label($selected['hour'] + $picked) }}</span>
                <span>{{ $picked }} {{ $picked === 1 ? 'hr' : 'hrs' }}</span>
            </div>

            <a class="rn-btn primary full"
               href="{{ route('booking.details', ['court_id' => $selected['court_id'], 'date' => $date->toDateString(), 'start_hour' => $selected['hour'], 'hours' => $picked]) }}">Continue</a>
        @else
            <p class="rn-note">Tap one or more hours next to each other on one court.</p>
            <button type="button" class="rn-btn primary full" disabled>Continue</button>
        @endif
    </div>
</x-customer-layout>
