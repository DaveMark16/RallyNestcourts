@php
    $pickKeys = array_map(fn (array $pick) => $pick[0].'-'.$pick[1], $picks);
    // The page link with one hour added to the picks, or taken out.
    $toggle = fn (int $courtId, int $hour) => route('booking.slots', array_filter([
        'date' => $date->toDateString(),
        'slots' => implode(',', in_array($courtId.'-'.$hour, $pickKeys, true)
            ? array_diff($pickKeys, [$courtId.'-'.$hour])
            : [...$pickKeys, $courtId.'-'.$hour]),
    ])).'#h-'.$hour;
    $full = count($picks) >= $maxHours;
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

    <p class="rn-note">Tap the hours you want, on any court, up to {{ $maxHours }}. Tap a picked hour again to remove it.</p>

    <table class="rn-grid rn-slots">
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
                <tr id="h-{{ $hour }}">
                    <th>{{ hour_label($hour) }}</th>
                    @foreach ($courts as $court)
                        @php $cell = $grid[$court->id][$hour]; @endphp
                        <td>
                            @if (in_array($court->id.'-'.$hour, $pickKeys, true))
                                <a class="rn-slot sel" href="{{ $toggle($court->id, $hour) }}" aria-label="Remove {{ $court->name }} {{ hour_label($hour) }}">Selected</a>
                            @elseif ($cell['state'] === 'free' && $full)
                                <span class="rn-slot free capped" aria-disabled="true" title="You can book up to {{ $maxHours }} hours at once">Available</span>
                            @elseif ($cell['state'] === 'free')
                                <a class="rn-slot free" href="{{ $toggle($court->id, $hour) }}">Available</a>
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
        @if ($picks)
            <ul class="rn-pick-list">
                @foreach ($runs as $run)
                    <li>
                        <span>{{ $courts->firstWhere('id', $run['court_id'])?->name }} · {{ hour_label($run['start_hour']) }} to {{ hour_label($run['start_hour'] + $run['hours']) }}</span>
                        <span>{{ $run['hours'] }} {{ $run['hours'] === 1 ? 'hr' : 'hrs' }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="rn-pick-go">
                <span class="rn-pick-total">₱{{ number_format($total, 2) }}<small>{{ count($picks) }} {{ count($picks) === 1 ? 'hr' : 'hrs' }}{{ $full ? ' · max reached' : '' }}</small></span>
                <a class="rn-btn primary"
                   href="{{ route('booking.details', ['date' => $date->toDateString(), 'slots' => implode(',', $pickKeys)]) }}">Continue</a>
            </div>
        @else
            <div class="rn-pick-go">
                <span class="rn-pick-total muted">No hours picked</span>
                <button type="button" class="rn-btn primary" disabled>Continue</button>
            </div>
        @endif
    </div>
</x-customer-layout>
