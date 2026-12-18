<x-staff-layout :title="__('Open play')">
    @php $feeLabel = rtrim(rtrim(number_format((float) $session->fee, 2, '.', ''), '0'), '.'); @endphp

    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Open play</h1>
            <p class="rn-sub">
                {{ $session->session_date->format('D, j M Y') }} ·
                {{ hour_label($session->start_hour) }} to {{ hour_label($session->start_hour + $session->hours) }} ·
                ₱{{ $feeLabel }} per player
            </p>
        </div>
        @php
            $startsAt = $session->session_date->copy()->setTime($session->start_hour, 0);
            $endsAt = $startsAt->copy()->addHours($session->hours);
            $stateLabel = $session->status !== 'open'
                ? ucfirst($session->status)
                : (now()->lt($startsAt)
                    ? 'Starts '.hour_label($session->start_hour)
                    : (now()->lt($endsAt) ? 'Live now' : 'Ended'));
        @endphp

        <div class="rn-head-actions">
            <span class="rn-badge {{ $session->status === 'open' ? 'green' : '' }}">{{ $stateLabel }}</span>
        </div>
    </div>


    <div class="rn-split">
        <div class="rn-op-main">
            <div class="rn-op-courts">
                @foreach ($session->courts as $court)
                    @php $game = $courtGames[$court->id] ?? null; @endphp
                    <div class="rn-card rn-op-court">
                        <div class="rn-op-court-head">
                            <span class="rn-op-court-name"><x-court-mark />{{ $court->name }}</span>
                            <span class="rn-note">
                                {{ $game ? 'Playing since '.$game->started_at->format('g:i A') : 'Free' }}
                            </span>
                        </div>

                        @if ($game)
                            @php
                                $teamOne = $game->players->filter(fn ($p) => (int) ($p->pivot->team ?? 0) === 1)->values();
                                $teamTwo = $game->players->filter(fn ($p) => (int) ($p->pivot->team ?? 0) === 2)->values();
                                if ($teamOne->isEmpty() && $teamTwo->isEmpty()) {
                                    $all = $game->players->values();
                                    $teamOne = $all->slice(0, 2)->values();
                                    $teamTwo = $all->slice(2, 2)->values();
                                }
                            @endphp
                            <p class="rn-note rn-op-vs">
                                {{ $teamOne->pluck('name')->join(' & ') }}
                                <span class="rn-op-vs-mark">vs</span>
                                {{ $teamTwo->pluck('name')->join(' & ') }}
                            </p>

                            <form method="POST" action="{{ route('open-play.games.end', [$session, $game]) }}">
                                @csrf
                                <button type="submit" class="rn-btn block">End game</button>
                            </form>
                        @else
                            <p class="rn-note">
                                {{ $queuedPlayers->count() >= 4 ? 'The next 4 in line are ready' : 'The next 4 in line are not ready yet' }}
                            </p>

                            <form method="POST" action="{{ route('open-play.games.start', $session) }}">
                                @csrf
                                <input type="hidden" name="court_id" value="{{ $court->id }}">
                                <button type="submit" class="rn-btn primary block" @disabled($queuedPlayers->count() < 4)>
                                    Call next 4
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="rn-card rn-op-card">
                <div class="rn-op-head">
                    <h3>Next up</h3>
                    <span class="rn-note">{{ $queuedPlayers->count() }} in line</span>
                </div>

                @if ($queuedPlayers->isEmpty())
                    <p class="rn-note">No one is in the line.</p>
                @else
                    <div class="rn-op-scroll">
                        <div class="rn-op-label">Next game</div>

                        @foreach ($queuedPlayers as $index => $player)
                            @if ($index === 4)
                                <div class="rn-op-label">After that</div>
                            @endif

                            <div class="rn-op-row {{ $index < 4 ? 'next' : '' }}">
                                <span class="rn-op-rank">{{ $index + 1 }}</span>
                                <span class="rn-op-name">{{ $player->name }}</span>
                                <span class="rn-note">{{ $player->games_played }} {{ $player->games_played === 1 ? 'game' : 'games' }} · Break</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <aside class="rn-side-panel">
            <h3>Check-in</h3>

            <p class="rn-note">
                {{ $signedUp }} of {{ $session->max_players }} signed up ·
                {{ $checkedIn }} checked in ·
                {{ $gamesPlayed }} {{ $gamesPlayed === 1 ? 'game' : 'games' }} played
            </p>

            @foreach ($pendingPlayers as $player)
                <div class="rn-checkin-row">
                    <div>
                        <b>{{ $player->name }}</b>
                        <span class="rn-note">
                            @if ($player->down_payment !== null)
                                {{ $player->reference }} · online, ₱{{ number_format((float) $player->down_payment, 2) }} down paid · ₱{{ number_format($player->balanceDue(), 2) }} to pay
                            @else
                                {{ 'OP-'.str_pad((string) $player->id, 4, '0', STR_PAD_LEFT) }} · to pay
                            @endif
                        </span>
                    </div>

                    <form method="POST" action="{{ route('open-play.players.charge', [$session, $player]) }}">
                        @csrf
                        <button type="submit" class="rn-btn sm">Check in</button>
                    </form>
                </div>
            @endforeach

            <h3>Walk-in player</h3>

            @if ($session->status === 'open')
                <form method="POST" action="{{ route('open-play.players.add', $session) }}" class="rn-form">
                    @csrf

                    <label class="rn-field">Player name
                        <input type="text" name="name" maxlength="100" placeholder="e.g. Ana Reyes" required>
                    </label>

                    <div class="rn-kv">
                        <span>Open play fee</span>
                        <span>₱{{ $feeLabel }}</span>
                    </div>

                    <button type="submit" class="rn-btn primary block">Add fee to sale</button>
                </form>

                <p class="rn-note">Walk-ins join the end of the line once the fee is paid in POS.</p>
            @else
                <p class="rn-note">This session is closed.</p>
            @endif
        </aside>
    </div>
</x-staff-layout>
