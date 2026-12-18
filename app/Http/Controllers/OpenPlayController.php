<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Court;
use App\Models\OpenPlayGame;
use App\Models\OpenPlayPlayer;
use App\Models\OpenPlaySession;
use App\Services\Availability;
use App\Services\BookingLock;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OpenPlayController extends Controller
{
    /**
     * List of open play sessions.
     */
    public function index(Request $request, Availability $availability): View|RedirectResponse
    {
        // The onsite manager runs the session, so skip the list of sessions
        // and open the next session page itself.
        if ($request->user()->role === 'onsite_manager') {
            $next = OpenPlaySession::query()
                ->where('status', 'open')
                ->whereDate('session_date', '>=', today())
                ->orderBy('session_date')
                ->orderBy('start_hour')
                ->first();

            if ($next) {
                return redirect()->route('open-play.show', $next);
            }
        }

        $sessions = OpenPlaySession::query()
            ->whereDate('session_date', '>=', today())
            ->with(['courts', 'players'])
            ->withCount('games')
            ->orderBy('session_date')
            ->orderBy('start_hour')
            ->limit(100)
            ->get();

        return view('open-play.index', [
            'sessions' => $sessions,
            'courts' => $availability->courts(),
            'setting' => $availability->setting(),
        ]);
    }

    /**
     * Start a new open play session.
     */
    public function store(Request $request, Availability $availability, BookingLock $lock): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:today +1 year'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'end_hour' => ['required', 'integer', 'min:1', 'max:24', 'gt:start_hour'],
            'courts' => ['required', 'string'],
            'fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'max_players' => ['required', 'integer', 'min:4', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();
        $startHour = (int) $data['start_hour'];
        $hours = (int) $data['end_hour'] - $startHour;

        $active = $availability->courts()->pluck('id')->all();
        $courtIds = $data['courts'] === 'all' ? $active : [(int) $data['courts']];

        // A tampered or switched-off court id would make a session with no court check.
        if ($courtIds === [] || array_diff($courtIds, $active) !== []) {
            throw ValidationException::withMessages(['courts' => 'Pick an active court.']);
        }

        // The courts must be free for the whole session. The check and the
        // save happen under the court lock, so no booking can slip in between.
        $session = DB::transaction(function () use ($request, $availability, $lock, $data, $date, $startHour, $hours, $courtIds) {
            $lock->hold();

            $chosen = Court::query()->whereIn('id', $courtIds)->get()->keyBy('id');

            foreach ($chosen as $court) {
                if (! $availability->isFree($court->id, $date, $startHour, $hours)) {
                    throw ValidationException::withMessages([
                        'courts' => $court->name.' is not free for that time.',
                    ]);
                }
            }

            $session = OpenPlaySession::create([
                'session_date' => $date->toDateString(),
                'start_hour' => $startHour,
                'hours' => $hours,
                'fee' => round((float) $data['fee'], 2),
                'max_players' => (int) $data['max_players'],
                'status' => 'open',
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $session->courts()->sync($courtIds);

            return $session;
        });

        AuditLog::record('openplay.started', $session, [
            'date' => $session->session_date->toDateString(),
            'start_hour' => $session->start_hour,
            'hours' => $session->hours,
            'courts' => $courtIds,
            'fee' => (float) $session->fee,
        ]);

        return redirect()
            ->route('open-play.index')
            ->with('status', 'Open play session started.');
    }

    /**
     * One session: the queue, the games, the players.
     */
    public function show(OpenPlaySession $session): View
    {
        $session->load(['courts', 'players', 'games.players', 'games.court']);

        $activeGames = $session->games->whereNull('ended_at')->values();

        $activeGamePlayerIds = $activeGames
            ->flatMap(fn (OpenPlayGame $game) => $game->players->pluck('id'))
            ->all();

        // Cancelled players left the session, so they are not in the line.
        // Online sign-ups appear once their down payment is in.
        $players = $session->players
            ->where('status', '!=', 'cancelled')
            ->reject(fn (OpenPlayPlayer $player) => $player->awaitingOnlinePayment());

        // A player joins the line after the fee is paid at the desk.
        $queuedPlayers = $players
            ->where('status', 'paid')
            ->whereNotIn('id', $activeGamePlayerIds)
            ->sortBy('queue_position')
            ->values();

        return view('open-play.show', [
            'session' => $session,
            'queuedPlayers' => $queuedPlayers,
            'courtGames' => $activeGames->keyBy('court_id'),
            'pendingPlayers' => $players->where('status', 'pending')->sortBy('queue_position')->values(),
            'signedUp' => $players->count(),
            'checkedIn' => $players->where('status', 'paid')->count(),
            'gamesPlayed' => $session->games->whereNotNull('ended_at')->count(),
            'fee' => (float) $session->fee,
        ]);
    }

    /**
     * Add a player to the line.
     */
    public function addPlayer(Request $request, OpenPlaySession $session): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', CustomerBookingController::NAME_FORMAT],
            'mobile' => ['nullable', 'string', 'max:20', CustomerBookingController::MOBILE_FORMAT],
            'email' => ['nullable', 'email', 'max:150'],
        ]);

        // Lock the session while the cap and the next place in line are read,
        // so two clicks cannot take the last place.
        $player = DB::transaction(function () use ($session, $data) {
            $fresh = OpenPlaySession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'open') {
                throw ValidationException::withMessages(['player' => 'This session is closed.']);
            }

            if ($fresh->players()->where('status', '!=', 'cancelled')->count() >= $fresh->max_players) {
                throw ValidationException::withMessages(['player' => 'The session is full.']);
            }

            $nextPosition = ((int) $fresh->players()->max('queue_position')) + 1;

            $player = OpenPlayPlayer::create([
                'open_play_session_id' => $fresh->id,
                'name' => $data['name'],
                'mobile' => $data['mobile'] ?? null,
                'email' => $data['email'] ?? null,
                'source' => 'walkin',
                'status' => 'pending',
                'amount' => $fresh->fee,
                'queue_position' => $nextPosition,
            ]);

            AuditLog::record('openplay.player_added', $player, [
                'session_id' => $fresh->id,
                'name' => $player->name,
                'position' => $player->queue_position,
            ]);

            return $player;
        });

        // The walk-in joins the line once the desk pays the fee in the POS.
        $cart = session('pos_cart', []);
        $cart[] = [
            'kind' => 'open_play_fee',
            'item_id' => null,
            'booking_id' => null,
            'player_id' => $player->id,
            'description' => 'Open play · '.$player->name.' · '.$session->session_date->format('j M'),
            'quantity' => 1,
            'unit_price' => (float) $session->fee,
        ];
        session(['pos_cart' => $cart]);

        return redirect()
            ->route('pos.index')
            ->with('status', $player->name.' is in the line. The ₱'.number_format((float) $session->fee, 2).' fee is in the cart.');
    }

    /**
     * Start a game with the first 4 players in the line.
     */
    public function startGame(Request $request, OpenPlaySession $session): RedirectResponse
    {
        $data = $request->validate([
            'court_id' => ['nullable', 'integer'],
        ]);

        $game = DB::transaction(function () use ($session, $data) {
            // One lock on the session row: a double click cannot put the same
            // four players on two courts.
            $fresh = OpenPlaySession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'open') {
                throw ValidationException::withMessages(['game' => 'This session is closed.']);
            }

            $activeGamePlayerIds = $fresh->games()
                ->whereNull('ended_at')
                ->with('players')
                ->get()
                ->flatMap(fn (OpenPlayGame $game) => $game->players->pluck('id'))
                ->all();

            // Same line as the session page: only players who paid at the desk.
            $queued = $fresh->players()
                ->where('status', 'paid')
                ->whereNotIn('id', $activeGamePlayerIds)
                ->orderBy('queue_position')
                ->limit(4)
                ->get();

            if ($queued->count() < 4) {
                throw ValidationException::withMessages(['game' => 'You need 4 players in the line to start a game.']);
            }

            // The "Call next 4" button on a court card names that court.
            if (! empty($data['court_id'])) {
                $freeCourt = $fresh->courts()->whereKey((int) $data['court_id'])->first();

                if (! $freeCourt) {
                    throw ValidationException::withMessages(['game' => 'That court is not part of this session.']);
                }

                if ($fresh->games()->whereNull('ended_at')->where('court_id', $freeCourt->id)->exists()) {
                    throw ValidationException::withMessages(['game' => $freeCourt->name.' already has a game.']);
                }
            } else {
                $freeCourt = $fresh->courts()
                    ->whereNotIn('id', $fresh->games()->whereNull('ended_at')->pluck('court_id'))
                    ->first();
            }

            if (! $freeCourt) {
                throw ValidationException::withMessages(['game' => 'No free court for this session.']);
            }

            $game = OpenPlayGame::create([
                'open_play_session_id' => $fresh->id,
                'court_id' => $freeCourt->id,
                'started_at' => now(),
            ]);

            // Split the four players into two pairs, so the court card can
            // show "A & B vs C & D".
            $attach = [];
            foreach ($queued->values() as $index => $player) {
                $attach[$player->id] = ['team' => $index < 2 ? 1 : 2];
            }
            $game->players()->attach($attach);

            AuditLog::record('openplay.game_started', $game, [
                'session_id' => $fresh->id,
                'court_id' => $freeCourt->id,
                'players' => $queued->pluck('name')->all(),
            ]);

            return ['game' => $game, 'court' => $freeCourt];
        });

        return back()->with('status', 'Game started on '.$game['court']->name.'.');
    }

    /**
     * End a game: the 4 players go to the back of the line.
     */
    public function endGame(Request $request, OpenPlaySession $session, OpenPlayGame $game): RedirectResponse
    {
        abort_unless($game->open_play_session_id === $session->id, 404);

        if ($game->ended_at !== null) {
            return back()->withErrors(['game' => 'This game already ended.']);
        }

        $game->load('players');
        $game->update(['ended_at' => now()]);

        $maxPosition = (int) $session->players()->max('queue_position');

        foreach ($game->players as $index => $player) {
            $player->update([
                'queue_position' => $maxPosition + $index + 1,
                'games_played' => $player->games_played + 1,
            ]);
        }

        AuditLog::record('openplay.game_ended', $game, [
            'session_id' => $session->id,
            'court_id' => $game->court_id,
            'players' => $game->players->pluck('name')->all(),
        ]);

        return back()->with('status', 'Game ended. The 4 players go to the back of the line.');
    }

    /**
     * Charge one player's fee through the POS.
     */
    public function chargePlayer(Request $request, OpenPlaySession $session, OpenPlayPlayer $player): RedirectResponse
    {
        if ($player->open_play_session_id !== $session->id) {
            abort(404);
        }

        if ($player->status !== 'pending' || $player->awaitingOnlinePayment()) {
            return back()->withErrors(['player' => $player->name.' has nothing to pay.']);
        }

        foreach (session('pos_cart', []) as $line) {
            if (($line['kind'] ?? null) === 'open_play_fee' && (int) ($line['player_id'] ?? 0) === $player->id) {
                return redirect()->route('pos.index')->withErrors(['cart' => $player->name.' fee is already in the cart.']);
            }
        }

        $cart = session('pos_cart', []);
        $cart[] = [
            'kind' => 'open_play_fee',
            'item_id' => null,
            'booking_id' => null,
            'player_id' => $player->id,
            'description' => ($player->down_payment !== null ? 'Open play balance · ' : 'Open play · ')
                .$player->name.' · '.$session->session_date->format('j M'),
            'quantity' => 1,
            'unit_price' => $player->balanceDue(),
        ];
        session(['pos_cart' => $cart]);

        return redirect()
            ->route('pos.index')
            ->with('status', $player->name.' fee is in the cart.');
    }

    /**
     * Close the session.
     */
    public function close(Request $request, OpenPlaySession $session): RedirectResponse
    {
        if ($session->status !== 'open') {
            return back()->withErrors(['session' => 'This session is already closed.']);
        }

        $cancelled = $request->input('status') === 'cancelled';

        DB::transaction(function () use ($session, $cancelled) {
            $session->update([
                'status' => $cancelled ? 'cancelled' : 'closed',
            ]);

            // A cancelled session frees its courts and drops its players.
            if ($cancelled) {
                $session->players()->update(['status' => 'cancelled']);
            }
        });

        AuditLog::record('openplay.closed', $session, [
            'session_id' => $session->id,
            'status' => $session->status,
        ]);

        return redirect()
            ->route('open-play.index', ['date' => $session->session_date->toDateString()])
            ->with('status', 'Session closed.');
    }
}
