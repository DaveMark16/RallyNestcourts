@php
    $selectedCourt = $selected ? $courts->firstWhere('id', $selected['court_id']) : null;
    $walkInHref = $walkIn
        ? route('courts.index', ['date' => $date->toDateString(), 'court' => $walkIn['court_id'], 'hour' => $walkIn['hour']])
        : route('courts.index', ['date' => $date->toDateString()]).'#courts-grid';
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
            <a class="rn-btn primary" href="{{ $walkInHref }}">+ Walk-in booking</a>
        </div>
    </div>

    <div class="rn-dates">
        @foreach ($days as $day)
            <a class="rn-date {{ $day->isSameDay($date) ? 'on' : '' }}"
               href="{{ route('courts.index', ['date' => $day->toDateString()]) }}">
                <small>{{ $day->isToday() ? 'Today' : $day->format('D') }}</small>
                <b>{{ $day->format('j') }}</b>
            </a>
        @endforeach
    </div>

    <div class="rn-split">
        <div class="rn-card rn-grid-card" id="courts-grid">
            <div class="rn-grid-scroll">
            <table class="rn-grid equal">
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
                                    $isSelected = $selected
                                        && $selected['court_id'] === $court->id
                                        && $selected['hour'] === $hour;
                                @endphp
                                <td data-court="{{ $court->id }}" data-hour="{{ $hour }}">
                                    @switch($cell['state'])
                                        @case('free')
                                            @php
                                                $slotHref = route('courts.index', ['date' => $date->toDateString(), 'court' => $court->id, 'hour' => $hour]);
                                            @endphp
                                            @if ($isSelected)
                                                <a class="rn-slot selected" data-href="{{ $slotHref }}">Selected for walk-in</a>
                                            @else
                                                <a class="rn-slot free" data-href="{{ $slotHref }}" href="{{ $slotHref }}">Open</a>
                                            @endif
                                            @break
                                        @case('booked')
                                            <a class="rn-slot booked"
                                               title="Move this booking"
                                               href="{{ route('courts.index', ['date' => $date->toDateString(), 'booking' => $cell['booking']->id]) }}">
                                                {{ booking_slot_label($cell['booking']) }}
                                            </a>
                                            @break
                                        @case('openplay')
                                            <a class="rn-slot openplay"
                                               title="Open the open play session"
                                               href="{{ route('open-play.show', $cell['session']) }}">Open play · {{ $cell['session']?->players_count ?? 0 }} in line</a>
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
                    <span>{{ $booking->status === 'paid' ? ($booking->balanceDue() > 0 ? 'Down payment paid' : 'Paid') : ucfirst($booking->status) }}</span>
                </div>
                @if ($booking->balanceDue() > 0)
                    <div class="rn-kv">
                        <span>Balance due</span>
                        <span>₱{{ number_format($booking->balanceDue(), 2) }}</span>
                    </div>
                    <form method="POST" action="{{ route('pos.balance.add', $booking) }}">
                        @csrf
                        <button type="submit" class="rn-btn primary block">Collect ₱{{ number_format($booking->balanceDue(), 2) }} balance in POS</button>
                    </form>
                @endif

                <h3>Move this booking</h3>
                <p class="rn-note">
                    For rain or a changed plan. The ₱{{ number_format($fee, 2) }} reschedule fee goes to the POS.
                </p>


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

                <div class="rn-kv">
                    <span>Court</span>
                    <span><x-court-mark />{{ $selectedCourt?->name }}</span>
                </div>
                <div class="rn-kv">
                    <span>Date</span>
                    <span>{{ $date->format('D, j M') }}</span>
                </div>
                <div class="rn-kv">
                    <span>Time</span>
                    <span id="rn-walkin-time">{{ hour_label($selected['hour']) }} to {{ hour_label($selected['hour'] + 1) }}</span>
                </div>


                <form method="POST" action="{{ route('walkin.store') }}" class="rn-form"
                      id="rn-walkin-form"
                      data-start="{{ $selected['hour'] }}"
                      data-court="{{ $selected['court_id'] }}"
                      data-rate="{{ (float) $setting->court_rate }}">
                    @csrf
                    <input type="hidden" name="court_id" value="{{ $selected['court_id'] }}">
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <input type="hidden" name="start_hour" value="{{ $selected['hour'] }}">

                    <label class="rn-field">Customer name (optional)
                        <input type="text" name="name" maxlength="100" placeholder="Walk-in">
                    </label>

                    <div class="rn-field">Hours
                        <div class="rn-stepper">
                            <button type="button" class="rn-step" data-step="-1" aria-label="One hour less">−</button>
                            <input type="text" name="hours" id="rn-walkin-hours" value="1" inputmode="numeric" readonly
                                   data-min="1" data-max="{{ $maxHours }}">
                            <button type="button" class="rn-step" data-step="1" aria-label="One hour more">+</button>
                        </div>
                    </div>

                    <div class="rn-kv">
                        <span>Court fee</span>
                        <span id="rn-walkin-fee">₱{{ number_format((float) $setting->court_rate, 0) }}</span>
                    </div>

                    <button type="submit" class="rn-btn primary block">Send to POS</button>

                    <a class="rn-btn block" href="{{ route('courts.index', ['date' => $date->toDateString()]) }}">Cancel</a>

                    <p class="rn-note">The slot is held now and confirmed once the sale is completed in POS.</p>
                </form>
            @else
                <h3>Walk-in booking</h3>

                <p class="rn-note">
                    Click an open slot to book a walk-in, or click a booked slot to see its details.
                </p>

                <a class="rn-btn primary block" href="{{ $walkInHref }}">+ Walk-in booking</a>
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
        @if (! $booking)
            <script>
                // Keep the grid current while the desk watches it. Pause when a
                // panel is open or a field has focus, so no input is lost.
                @if (! $selected)
                    setInterval(function () {
                        var field = document.activeElement;
                        if (field && ['INPUT', 'SELECT', 'TEXTAREA'].indexOf(field.tagName) !== -1) return;
                        if (document.visibilityState !== 'visible') return;
                        window.location.reload();
                    }, 15000);
                @endif

                // Hours stepper: the fee and the end time follow the hours.
                (function () {
                    var form = document.getElementById('rn-walkin-form');
                    if (!form) return;

                    var grid = document.getElementById('courts-grid');
                    var input = document.getElementById('rn-walkin-hours');
                    var fee = document.getElementById('rn-walkin-fee');
                    var time = document.getElementById('rn-walkin-time');
                    var start = Number(form.dataset.start);
                    var court = form.dataset.court;
                    var rate = Number(form.dataset.rate);

                    function label(hour) {
                        var h = ((hour % 24) + 24) % 24;
                        var suffix = h < 12 ? 'AM' : 'PM';
                        var shown = h % 12 === 0 ? 12 : h % 12;
                        return shown + ':00 ' + suffix;
                    }

                    // Green cells follow the hours. A booked or blocked cell stops the run.
                    function markGrid(hours) {
                        if (!grid) return;

                        var picked = [];
                        for (var hour = start; hour < start + hours; hour++) {
                            var td = grid.querySelector('td[data-court="' + court + '"][data-hour="' + hour + '"]');
                            var slot = td ? td.querySelector('[data-href]') : null;
                            if (!slot) break;
                            picked.push(slot);
                        }

                        grid.querySelectorAll('td[data-court="' + court + '"] [data-href]').forEach(function (slot) {
                            var on = picked.indexOf(slot) !== -1;
                            slot.className = on ? 'rn-slot selected' : 'rn-slot free';
                            slot.textContent = on ? 'Selected for walk-in' : 'Open';
                            if (on) {
                                slot.removeAttribute('href');
                            } else {
                                slot.setAttribute('href', slot.dataset.href);
                            }
                        });
                    }

                    function draw() {
                        var hours = Number(input.value) || 1;
                        fee.textContent = '₱' + (rate * hours).toLocaleString('en-US', { maximumFractionDigits: 0 });
                        time.textContent = label(start) + ' to ' + label(start + hours);
                        markGrid(hours);
                    }

                    form.querySelectorAll('.rn-step').forEach(function (button) {
                        button.addEventListener('click', function () {
                            var min = Number(input.dataset.min);
                            var max = Number(input.dataset.max);
                            var next = (Number(input.value) || 1) + Number(button.dataset.step);
                            input.value = Math.min(max, Math.max(min, next));
                            draw();
                        });
                    });

                    draw();
                })();
            </script>
        @endif
    @endpush
</x-staff-layout>
