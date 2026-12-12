@php
    $selectedCourt = $selected ? $courts->firstWhere('id', $selected['court_id']) : null;
@endphp

<x-staff-layout :title="__('Today\'s courts')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">{{ $date->isToday() ? "Today's courts" : $date->format('D, j M Y') }}</h1>
            <p class="rn-sub">{{ $date->format('D, j M Y') }} · auto-refresh every 15 s</p>
        </div>
        <div class="rn-head-actions">
            <span class="rn-badge green live">Live</span>
            <a class="rn-btn" href="{{ route('walkin-reschedule.index') }}">Walk-in reschedule</a>
            <a class="rn-btn primary" href="#courts-grid">+ Walk-in booking</a>
        </div>
    </div>

    <div class="rn-dates">
        @foreach ($days as $day)
            <a class="rn-date {{ $day->isSameDay($date) ? 'on' : '' }}"
               href="{{ route('courts.index', ['date' => $day->toDateString()]) }}">
                <small>{{ $day->format('D') }}</small>
                <b>{{ $day->format('j') }}</b>
            </a>
        @endforeach
    </div>

    <div class="rn-split">
        <div class="rn-card rn-grid-card" id="courts-grid">
            <div class="rn-grid-scroll">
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
                                    @switch($cell['state'])
                                        @case('free')
                                            <a class="rn-slot free"
                                               href="{{ route('courts.index', ['date' => $date->toDateString(), 'court' => $court->id, 'hour' => $hour]) }}">Open</a>
                                            @break
                                        @case('booked')
                                            <a class="rn-slot booked"
                                               title="Move this booking"
                                               href="{{ route('courts.index', ['date' => $date->toDateString(), 'booking' => $cell['booking']->id]) }}">
                                                {{ booking_slot_label($cell['booking']) }}
                                            </a>
                                            @break
                                        @case('openplay')
                                            <span class="rn-slot openplay">Open play · {{ $cell['session']?->players_count ?? 0 }} in line</span>
                                            @break
                                        @case('blocked')
                                            <span class="rn-slot blocked" title="{{ $cell['block']?->reason ?? 'Blocked' }}">Unavailable</span>
                                            @break
                                        @default
                                            <span class="rn-slot past">Past</span>
                                    @endswitch
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>

        <aside class="rn-side-panel">
            @if ($booking)
                <h3>{{ $booking->reference }} · {{ $booking->court?->name }}</h3>

                <div class="rn-kv">
                    <span>Name</span>
                    <span>{{ $booking->customer_name }}</span>
                </div>
                <div class="rn-kv">
                    <span>Mobile</span>
                    <span>{{ $booking->customer_mobile ?? '—' }}</span>
                </div>
                <div class="rn-kv">
                    <span>Time</span>
                    <span>{{ $booking->booking_date->format('D, j M') }} · {{ hour_label($booking->start_hour) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Hours</span>
                    <span>{{ $booking->hours }}</span>
                </div>
                <div class="rn-kv">
                    <span>Total</span>
                    <span>₱{{ number_format((float) $booking->amount, 2) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Status</span>
                    <span>{{ $booking->status === 'paid' ? 'Paid' : ucfirst($booking->status) }}</span>
                </div>

                <h3>Move this booking</h3>
                <p class="rn-note">
                    For rain or a changed plan. The ₱{{ number_format($fee, 2) }} reschedule fee goes to the POS.
                </p>

                @error('slot')
                    <div class="rn-err">{{ $message }}</div>
                @enderror
                @error('date')
                    <div class="rn-err">{{ $message }}</div>
                @enderror
                @error('start_hour')
                    <div class="rn-err">{{ $message }}</div>
                @enderror

                <form method="POST" action="{{ route('bookings.move', $booking) }}" class="rn-form">
                    @csrf

                    <label class="rn-field">Reason
                        <select name="reason">
                            @foreach (\App\Models\RescheduleRequest::reasons() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="rn-field">New date
                        <input type="date" name="date" value="{{ $date->toDateString() }}" min="{{ today()->toDateString() }}" required>
                    </label>

                    <label class="rn-field">New start
                        <select name="start_hour">
                            @foreach ($hours as $hour)
                                <option value="{{ $hour }}" @selected($hour === $booking->start_hour)>
                                    {{ hour_label($hour) }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="rn-field">Note (optional)
                        <input type="text" name="note" maxlength="500" placeholder="Rain stopped play">
                    </label>

                    <button type="submit" class="rn-btn primary">Move and charge ₱{{ number_format($fee, 2) }}</button>
                </form>

                <a class="rn-btn" href="{{ route('courts.index', ['date' => $date->toDateString()]) }}">Back to the grid</a>
            @elseif ($selected)
                <h3>Walk-in booking</h3>

                @if ($errors->has('slot'))
                    <div class="rn-err">{{ $errors->first('slot') }}</div>
                @endif

                <form method="POST" action="{{ route('walkin.store') }}" class="rn-form">
                    @csrf
                    <input type="hidden" name="court_id" value="{{ $selected['court_id'] }}">
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <input type="hidden" name="start_hour" value="{{ $selected['hour'] }}">

                    <label class="rn-field">Name (optional)
                        <input type="text" name="name" maxlength="100" placeholder="Walk-in">
                    </label>

                    <label class="rn-field">Mobile (optional)
                        <input type="text" name="mobile" maxlength="20" placeholder="0917 000 0000">
                    </label>

                    <label class="rn-field">Hours
                        <select name="hours">
                            @for ($i = 1; $i <= $maxHours; $i++)
                                <option value="{{ $i }}">{{ $i }} {{ $i === 1 ? 'hour' : 'hours' }}</option>
                            @endfor
                        </select>
                    </label>

                    <p class="rn-note">₱{{ number_format((float) $setting->court_rate) }} per hour. The fee goes to the POS.</p>

                    <button type="submit" class="rn-btn primary">Add to POS</button>
                </form>

                <h3>Block this slot</h3>

                @error('block')
                    <div class="rn-err">{{ $message }}</div>
                @enderror

                <form method="POST" action="{{ route('blocks.store') }}" class="rn-form">
                    @csrf
                    <input type="hidden" name="court_id" value="{{ $selected['court_id'] }}">
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <input type="hidden" name="start_hour" value="{{ $selected['hour'] }}">

                    <label class="rn-field">Hours to block
                        <select name="hours">
                            @for ($i = 1; $i <= $maxHours; $i++)
                                <option value="{{ $i }}">{{ $i }} {{ $i === 1 ? 'hour' : 'hours' }}</option>
                            @endfor
                        </select>
                    </label>

                    <label class="rn-field">Reason (optional)
                        <input type="text" name="reason" maxlength="150" placeholder="Maintenance">
                    </label>

                    <button type="submit" class="rn-btn">Block this slot</button>
                </form>
            @else
                <h3>Walk-in booking</h3>

                <p class="rn-note">
                    Click an open slot to book a walk-in, or click a booked slot to see its details.
                </p>

                <a class="rn-btn primary block" href="#courts-grid">+ Walk-in booking</a>
            @endif

            @if ($blocks->isNotEmpty())
                <h3>Blocked this day</h3>

                @foreach ($blocks as $block)
                    <div class="rn-kv">
                        <span>
                            {{ $block->court?->name }} · {{ hour_label($block->start_hour) }} to {{ hour_label($block->start_hour + $block->hours) }}
                            @if ($block->reason)
                                <br><span class="rn-note">{{ $block->reason }}</span>
                            @endif
                        </span>
                        <form method="POST" action="{{ route('blocks.destroy', $block) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rn-btn sm">Remove</button>
                        </form>
                    </div>
                @endforeach
            @endif
        </aside>
    </div>

    @push('scripts')
        @if (! $selected && ! $booking)
            <script>
                // Keep the grid current while the desk watches it. Pause when a
                // panel is open or a field has focus, so no input is lost.
                setInterval(function () {
                    var field = document.activeElement;
                    if (field && ['INPUT', 'SELECT', 'TEXTAREA'].indexOf(field.tagName) !== -1) return;
                    if (document.visibilityState !== 'visible') return;
                    window.location.reload();
                }, 15000);
            </script>
        @endif
    @endpush
</x-staff-layout>
