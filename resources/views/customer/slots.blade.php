@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
    $selectedCourt = $selected ? $courts->firstWhere('id', $selected['court_id']) : null;
@endphp

<x-customer-layout :title="__('Choose a slot')" :back="route('home')">
    <div class="rn-steps">
        <span class="on">1 Choose a slot</span>
        <span>2 Your details</span>
        <span>3 Booked</span>
    </div>

    @error('slot')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-dates">
        @foreach ($days as $day)
            <a class="rn-date {{ $day->isSameDay($date) ? 'on' : '' }}"
               href="{{ route('booking.slots', ['date' => $day->toDateString()]) }}">
                <small>{{ $day->format('D') }}</small>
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
                    <th>{{ $hourLabel($hour) }}</th>
                    @foreach ($courts as $court)
                        @php $cell = $grid[$court->id][$hour]; @endphp
                        <td>
                            @if ($selected && $selected['court_id'] === $court->id && $selected['hour'] === $hour)
                                <span class="rn-slot sel">Selected</span>
                            @elseif ($cell['state'] === 'free')
                                <a class="rn-slot free"
                                   href="{{ route('booking.slots', ['date' => $date->toDateString(), 'court' => $court->id, 'hour' => $hour]) }}">Available</a>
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

    <div class="rn-card soft">
        @if ($selected)
            <div class="rn-kv">
                <span>{{ $selectedCourt?->name }} · {{ $hourLabel($selected['hour']) }}</span>
                <span>{{ $date->format('D, j M') }}</span>
            </div>

            <form method="GET" action="{{ route('booking.details') }}" class="rn-form">
                <input type="hidden" name="court_id" value="{{ $selected['court_id'] }}">
                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                <input type="hidden" name="start_hour" value="{{ $selected['hour'] }}">

                <label class="rn-field">How many hours?
                    <select name="hours">
                        @for ($i = 1; $i <= $maxHours; $i++)
                            <option value="{{ $i }}">{{ $i }} {{ $i === 1 ? 'hour' : 'hours' }}</option>
                        @endfor
                    </select>
                </label>

                <div class="rn-kv">
                    <span>Rate</span>
                    <span>₱{{ number_format((float) $setting->court_rate) }} per hour</span>
                </div>

                <button type="submit" class="rn-btn primary full">Continue</button>
            </form>
        @else
            <p class="rn-note">Tap a free hour on one court. You can book up to 4 hours in a row.</p>
        @endif
    </div>
</x-customer-layout>
