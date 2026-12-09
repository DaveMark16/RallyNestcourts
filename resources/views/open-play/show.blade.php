@php
    $hourLabel = fn (int $hour) => ($hour % 12 === 0 ? 12 : $hour % 12).':00 '.($hour < 12 || $hour === 24 ? 'AM' : 'PM');
@endphp

<x-staff-layout :title="__('Open play')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">
                Open play · {{ $session->session_date->format('D, j M Y') }}
            </h1>
            <p class="rn-sub">
                {{ $hourLabel($session->start_hour) }} for {{ $session->hours }} hour(s) ·
                {{ $session->courts->pluck('name')->join(', ') }} ·
                ₱{{ number_format((float) $session->fee, 2) }} per player
            </p>
        </div>
        <span class="rn-badge {{ $session->status === 'open' ? 'green' : 'warn' }}">
            {{ ucfirst($session->status) }}
        </span>
    </div>

    @if (session('status'))
        <div class="rn-flash">{{ session('status') }}</div>
    @endif

    @error('player')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('game')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('session')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <div class="rn-split">
        <div class="rn-card">
            <h3>Active games</h3>

            @if ($activeGames->isEmpty())
                <p class="rn-note">No game is running.</p>
            @else
                @foreach ($activeGames as $game)
                    <div class="rn-card rn-mini-card">
                        <div class="rn-kv">
                            <span>{{ $game->court?->name }}</span>
                            <span>Started {{ $game->started_at->format('g:i A') }}</span>
                        </div>
                        <ul class="rn-pol">
                            @foreach ($game->players as $player)
                                <li>{{ $player->name }}</li>
                            @endforeach
                        </ul>
                        <form method="POST" action="{{ route('open-play.games.end', [$session, $game]) }}">
                            @csrf
                            <button type="submit" class="rn-btn primary">End game</button>
                        </form>
                    </div>
                @endforeach
            @endif

            <h3>Queue ({{ $queuedPlayers->count() }})</h3>

            @if ($queuedPlayers->isEmpty())
                <p class="rn-note">No one is in the line.</p>
            @else
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Games</th>
                            <th>Paid</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($queuedPlayers as $player)
                            <tr>
                                <td>{{ $player->queue_position }}</td>
                                <td>
                                    {{ $player->name }}<br>
                                    <span class="rn-note">{{ $player->mobile ?? '—' }}</span>
                                </td>
                                <td>{{ $player->games_played }}</td>
                                <td>
                                    @if ($player->status === 'paid')
                                        <span class="rn-badge green">Paid</span>
                                    @else
                                        <span class="rn-badge warn">Unpaid</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($player->status !== 'paid')
                                        <form method="POST" action="{{ route('open-play.players.charge', [$session, $player]) }}">
                                            @csrf
                                            <button type="submit" class="rn-btn sm">Charge</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <aside class="rn-side-panel">
            @if ($session->status === 'open')
                <h3>Add a player</h3>

                <form method="POST" action="{{ route('open-play.players.add', $session) }}" class="rn-form">
                    @csrf
                    <label class="rn-field">Name
                        <input type="text" name="name" maxlength="100" required>
                    </label>
                    <label class="rn-field">Mobile (optional)
                        <input type="text" name="mobile" maxlength="20">
                    </label>
                    <label class="rn-field">Email (optional)
                        <input type="email" name="email" maxlength="150">
                    </label>
                    <button type="submit" class="rn-btn primary">Add to the line</button>
                </form>

                <h3>Start a game</h3>
                <p class="rn-note">
                    Takes the first 4 in the line on a free court.
                </p>
                <form method="POST" action="{{ route('open-play.games.start', $session) }}">
                    @csrf
                    <button type="submit" class="rn-btn primary" @disabled($queuedPlayers->count() < 4)>Start game</button>
                </form>

                <h3>Close session</h3>
                <form method="POST" action="{{ route('open-play.close', $session) }}" class="rn-form">
                    @csrf
                    <button type="submit" class="rn-btn">Close</button>
                </form>
            @else
                <p class="rn-note">This session is closed.</p>
            @endif

            @if ($finishedGames->isNotEmpty())
                <h3>Finished games</h3>
                @foreach ($finishedGames as $game)
                    <div class="rn-kv">
                        <span>{{ $game->court?->name }} · {{ $game->started_at->format('g:i A') }} to {{ $game->ended_at?->format('g:i A') }}</span>
                        <span class="rn-note">{{ $game->players->pluck('name')->join(', ') }}</span>
                    </div>
                @endforeach
            @endif
        </aside>
    </div>

    <a class="rn-btn" href="{{ route('open-play.index', ['date' => $session->session_date->toDateString()]) }}">Back to sessions</a>
</x-staff-layout>
