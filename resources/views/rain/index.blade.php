@php
    $moveCount = $rows->filter(fn ($row) => $row['slots'] !== [])->count();
    $mailText = $rows->map(function ($row) use ($date, $fee) {
        $booking = $row['booking'];
        $next = $row['slots'][0]['label'] ?? 'a new time';

        return 'Hi '.$booking->customer_name.', rain stopped play on '.$date->format('D, j M')
            .'. Your booking '.$booking->reference.' is now on '.$next
            .'. The ₱'.number_format($fee, 2).' fee is at the counter.'
            .' Reply if the new time does not work.';
    })->implode("\n\n");
@endphp

<x-staff-layout :title="__('Rain reschedule')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Rain reschedule</h1>
            <p class="rn-sub">Move every booking hit by bad weather in one go.</p>
        </div>
    </div>

    @error('moves')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('slots')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-steps">
        <span class="{{ $step === 1 ? 'on' : 'done' }}">1&nbsp;&nbsp;Select affected time</span>
        <span class="{{ $step === 2 ? 'on' : '' }}">2&nbsp;&nbsp;Choose new slots</span>
        <span>3&nbsp;&nbsp;Move and notify</span>
    </div>

    <form method="GET" action="{{ route('rain.index') }}" class="rn-filters">
        <label class="rn-field">Date
            <input type="date" name="date" value="{{ $date->toDateString() }}">
        </label>

        <label class="rn-field">From
            <select name="from">
                @foreach ($hours as $hour)
                    <option value="{{ $hour }}" @selected($hour === $from)>{{ hour_label($hour) }}</option>
                @endforeach
            </select>
        </label>

        <label class="rn-field">To
            <select name="to">
                @foreach ($hours as $hour)
                    <option value="{{ $hour + 1 }}" @selected($hour + 1 === $to)>{{ hour_label($hour + 1) }}</option>
                @endforeach
            </select>
        </label>

        <label class="rn-field">Courts
            <select name="court">
                <option value="all">All courts</option>
                @foreach ($courts as $court)
                    <option value="{{ $court->id }}" @selected($court->id === $courtId)>{{ $court->name }}</option>
                @endforeach
            </select>
        </label>

        <button type="submit" class="rn-btn primary">Find affected bookings</button>
    </form>

    @if ($rows->isEmpty())
        <div class="rn-card">
            <p class="rn-note">No paid booking sits in those hours on {{ $date->format('D, j M') }}.</p>
        </div>
    @else
        <form method="POST" action="{{ route('rain.move') }}" class="rn-rain-form" x-data="{ count: {{ $moveCount }}, mail: false }">
            @csrf
            <input type="hidden" name="date" value="{{ $date->toDateString() }}">
            <input type="hidden" name="from" value="{{ $from }}">
            <input type="hidden" name="to" value="{{ $to }}">
            <input type="hidden" name="court" value="{{ $courtId ?? 'all' }}">

            <div class="rn-card">
                <div class="rn-table-scroll">
                    <table class="rn-table">
                        <thead>
                            <tr>
                                <th>Move</th>
                                <th>Ref</th>
                                <th>Customer</th>
                                <th>Court</th>
                                <th>Time</th>
                                <th>Source</th>
                                <th>New slot</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    $booking = $row['booking'];
                                    $slots = $row['slots'];
                                @endphp
                                <tr x-data="{ on: true }">
                                    <td>
                                        @if ($slots !== [])
                                            <input type="checkbox" name="moves[]" value="{{ $booking->id }}" checked
                                                   x-model="on"
                                                   @change="count += $event.target.checked ? 1 : -1"
                                                   aria-label="Move {{ $booking->reference }}">
                                        @else
                                            <span class="rn-note">—</span>
                                        @endif
                                    </td>
                                    <td><b>{{ $booking->reference }}</b></td>
                                    <td>{{ $booking->customer_name }}</td>
                                    <td>{{ $booking->court?->name }}</td>
                                    <td>
                                        {{ hour_label($booking->start_hour) }} to {{ hour_label($booking->start_hour + $booking->hours) }}
                                    </td>
                                    <td>{{ $booking->source === 'online' ? 'Online' : 'Walk-in' }}</td>
                                    <td>
                                        @if ($slots === [])
                                            <span class="rn-badge warn">No free time</span>
                                        @else
                                            <div class="rn-slot-cell" x-data="{ edit: false, label: @js($slots[0]['label']) }">
                                                <span class="rn-slot-text" x-show="! edit" x-text="label"></span>
                                                <button type="button" class="rn-btn sm" x-show="! edit" @click="edit = true">Change</button>
                                                <select name="slots[{{ $booking->id }}]" x-show="edit"
                                                        aria-label="New slot for {{ $booking->reference }}"
                                                        @change="label = $event.target.selectedOptions[0].textContent.trim(); edit = false">
                                                    @foreach ($slots as $slot)
                                                        <option value="{{ $slot['value'] }}">{{ $slot['label'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($slots === [])
                                            <span class="rn-badge warn">Needs slot</span>
                                        @else
                                            <span class="rn-badge" :class="on ? 'd' : ''"
                                                  x-text="on ? 'Ready' : 'Skipped'">Ready</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rn-card">
                <label class="rn-check">
                    <input type="checkbox" name="block" value="1" checked>
                    <span>
                        Also block {{ hour_label($from) }} to {{ hour_label($to) }} on {{ $courtText }}
                        so nobody can book it.
                    </span>
                </label>

                <p class="rn-note">
                    Each moved booking costs ₱{{ number_format($fee, 2) }}.
                    The fee goes to the POS cart, so collect it at the counter.
                    No email is sent; call the customer.
                </p>

                <div class="rn-rain-actions">
                    <button type="button" class="rn-btn" @click="mail = true">Preview email</button>
                    <button type="submit" class="rn-btn primary" :disabled="count === 0">
                        Move <span x-text="count">{{ $moveCount }}</span>
                        <span x-text="count === 1 ? 'booking' : 'bookings'"></span>
                        and notify
                    </button>
                </div>
            </div>

            <div class="rn-overlay" x-show="mail" x-cloak @keydown.escape.window="mail = false">
                <div class="rn-dialog" role="dialog" aria-modal="true" aria-label="Email preview">
                    <h3>Email preview</h3>
                    <p class="rn-note">Email is not set up yet. Copy this text and send it by SMS, or call the customer.</p>
                    <p class="rn-mail">{{ $mailText }}</p>
                    <div class="rn-rain-actions">
                        <button type="button" class="rn-btn primary" @click="mail = false">Close</button>
                    </div>
                </div>
            </div>
        </form>
    @endif
</x-staff-layout>
