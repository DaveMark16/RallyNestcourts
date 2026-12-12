<x-staff-layout :title="__('Open play')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Open play</h1>
            <p class="rn-sub">Drop-in sessions: players pay per head and take turns in doubles games</p>
        </div>
    </div>

    @if (auth()->user()->role === 'onsite_manager')
        @php
            $nextSession = $sessions->firstWhere('status', 'open');
        @endphp

        <div class="rn-card">
            <h3>No open play session right now</h3>
            <p class="rn-note">
                The owner adds the sessions.
                @if ($nextSession)
                    This is the next one:
                    <b>{{ $nextSession->session_date->format('D j M') }},
                    {{ hour_label($nextSession->start_hour) }} to {{ hour_label($nextSession->start_hour + $nextSession->hours) }}</b>.
                @else
                    No session is scheduled yet.
                @endif
            </p>
        </div>
    @endif

    @unless (auth()->user()->role === 'onsite_manager')
    <div class="rn-card">
        <h3>New session</h3>

        @error('courts')
            <div class="rn-err">{{ $message }}</div>
        @enderror

        <form method="POST" action="{{ route('open-play.store') }}" class="rn-filters rn-op-form">
            @csrf

            <label class="rn-field rn-field-date">Date
                <input type="date" name="date" min="{{ today()->toDateString() }}"
                       value="{{ old('date', today()->toDateString()) }}" required>
            </label>

            <label class="rn-field">From
                <select name="start_hour" required>
                    @for ($hour = $setting->open_hour; $hour < $setting->close_hour; $hour++)
                        <option value="{{ $hour }}" @selected((int) old('start_hour', 19) === $hour)>{{ hour_label($hour) }}</option>
                    @endfor
                </select>
            </label>

            <label class="rn-field">To
                <select name="end_hour" required>
                    @for ($hour = $setting->open_hour + 1; $hour <= $setting->close_hour; $hour++)
                        <option value="{{ $hour }}" @selected((int) old('end_hour', 22) === $hour)>{{ hour_label($hour) }}</option>
                    @endfor
                </select>
            </label>

            <label class="rn-field">Courts
                <select name="courts" required>
                    <option value="all" @selected(old('courts', 'all') === 'all')>All courts</option>
                    @foreach ($courts as $court)
                        <option value="{{ $court->id }}" @selected((string) old('courts') === (string) $court->id)>{{ $court->name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="rn-field">Fee per player (₱)
                <input type="number" name="fee" step="0.01" min="0" required
                       value="{{ old('fee', rtrim(rtrim(number_format((float) $setting->open_play_fee, 2, '.', ''), '0'), '.')) }}">
            </label>

            <label class="rn-field">Max players
                <input type="number" name="max_players" min="4" max="100" required
                       value="{{ old('max_players', 24) }}">
            </label>

            <button type="submit" class="rn-btn primary">Add session</button>
        </form>

        <p class="rn-note">The session's courts and hours close for bookings, so nobody can book over it.</p>
    </div>
    @endunless

    <div class="rn-card">
        <div class="rn-table-scroll">
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>Session</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Courts</th>
                        <th>Fee</th>
                        <th>Players</th>
                        <th>Games</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $session)
                        @php
                            $status = match ($session->status) {
                                'open' => 'Scheduled',
                                'closed' => 'Closed',
                                default => 'Cancelled',
                            };
                            $allCourts = $session->courts->count() === $courts->count();
                            $fee = rtrim(rtrim(number_format((float) $session->fee, 2, '.', ''), '0'), '.');
                        @endphp
                        <tr>
                            <td><a class="rn-link" href="{{ route('open-play.show', $session) }}">OPS-{{ $session->id }}</a></td>
                            <td>{{ $session->session_date->format('D j M') }}</td>
                            <td>{{ hour_label($session->start_hour) }} to {{ hour_label($session->start_hour + $session->hours) }}</td>
                            <td>{{ $allCourts ? 'All courts' : $session->courts->pluck('name')->join(', ') }}</td>
                            <td>₱{{ $fee }}</td>
                            <td>{{ $session->players->count() }} / {{ $session->max_players }}</td>
                            <td>{{ $session->games_count }}</td>
                            <td><span class="rn-badge">{{ $status }}</span></td>
                            <td>
                                @if ($session->status === 'open')
                                    <div class="rn-head-actions">
                                        <form method="POST" action="{{ route('open-play.close', $session) }}">
                                            @csrf
                                            <input type="hidden" name="status" value="closed">
                                            <button type="submit" class="rn-btn sm">Close</button>
                                        </form>

                                        <form method="POST" action="{{ route('open-play.close', $session) }}"
                                              onsubmit="return confirm('Cancel this session?')">
                                            @csrf
                                            <input type="hidden" name="status" value="cancelled">
                                            <button type="submit" class="rn-btn sm">Cancel</button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="rn-note">No session yet. Add one above.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-staff-layout>
