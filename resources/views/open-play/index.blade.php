@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
@endphp

<x-staff-layout :title="__('Open play')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">{{ $date->isToday() ? "Open play" : $date->format('D, j M Y') }}</h1>
            <p class="rn-sub">One session, many players. Four players per game, then they go to the back of the line.</p>
        </div>
        <span class="rn-badge green live">₱{{ number_format((float) $setting->open_play_fee) }} per player</span>
    </div>

    <div class="rn-dates">
        @foreach ($days as $day)
            <a class="rn-date {{ $day->isSameDay($date) ? 'on' : '' }}"
               href="{{ route('open-play.index', ['date' => $day->toDateString()]) }}">
                <small>{{ $day->format('D') }}</small>
                <b>{{ $day->format('j') }}</b>
            </a>
        @endforeach
    </div>

    <div class="rn-split">
        <div class="rn-card">
            <h3>Sessions this day</h3>

            @if ($sessions->isEmpty())
                <p class="rn-note">No session yet. Start one on the right.</p>
            @else
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Courts</th>
                            <th>Players</th>
                            <th>Fee</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sessions as $session)
                            <tr>
                                <td>{{ $hourLabel($session->start_hour) }} · {{ $session->hours }} hr</td>
                                <td>{{ $session->courts->pluck('name')->join(', ') }}</td>
                                <td>{{ $session->players->count() }} / {{ $session->max_players }}</td>
                                <td>₱{{ number_format((float) $session->fee, 2) }}</td>
                                <td>
                                    <span class="rn-badge {{ $session->status === 'open' ? 'green' : 'warn' }}">
                                        {{ ucfirst($session->status) }}
                                    </span>
                                </td>
                                <td>
                                    <a class="rn-btn sm" href="{{ route('open-play.show', $session) }}">Open</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <aside class="rn-side-panel">
            <h3>Start a session</h3>

            @error('courts')
                <div class="rn-err">{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('open-play.store') }}" class="rn-form">
                @csrf
                <input type="hidden" name="date" value="{{ $date->toDateString() }}">

                <label class="rn-field">Start time
                    <select name="start_hour" required>
                        @for ($hour = $setting->open_hour; $hour < $setting->close_hour; $hour++)
                            <option value="{{ $hour }}">{{ $hourLabel($hour) }}</option>
                        @endfor
                    </select>
                </label>

                <label class="rn-field">Hours
                    <select name="hours">
                        @for ($i = 1; $i <= 6; $i++)
                            <option value="{{ $i }}" @selected($i === 2)>{{ $i }} {{ $i === 1 ? 'hour' : 'hours' }}</option>
                        @endfor
                    </select>
                </label>

                <label class="rn-field">Courts
                    @foreach ($courts as $court)
                        <label class="rn-check">
                            <input type="checkbox" name="courts[]" value="{{ $court->id }}">
                            <span>{{ $court->name }}</span>
                        </label>
                    @endforeach
                </label>

                <label class="rn-field">Fee per player (₱)
                    <input type="number" name="fee" step="0.01" min="0"
                           value="{{ number_format((float) $setting->open_play_fee, 2, '.', '') }}" required>
                </label>

                <label class="rn-field">Max players
                    <input type="number" name="max_players" min="4" max="100" value="24" required>
                </label>

                <label class="rn-field">Notes (optional)
                    <input type="text" name="notes" maxlength="500">
                </label>

                <button type="submit" class="rn-btn primary">Start session</button>
            </form>
        </aside>
    </div>
</x-staff-layout>
