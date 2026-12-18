<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\OpenPlayPlayer;
use App\Models\OpenPlaySession;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Xendit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Guests join an open play session online: terms, then a 50% non-refundable
 * down payment, the rest at the counter when they check in.
 */
class OpenPlayJoinController extends Controller
{
    public function form(OpenPlaySession $session): View
    {
        abort_unless($this->joinable($session), 404);

        return view('customer.open-play-join', [
            'session' => $session->load('courts'),
            'setting' => Setting::current(),
        ]);
    }

    public function store(Request $request, OpenPlaySession $session): RedirectResponse
    {
        abort_unless($this->joinable($session), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', CustomerBookingController::NAME_FORMAT],
            'mobile' => ['required', 'string', 'max:20', CustomerBookingController::MOBILE_FORMAT],
            'email' => ['nullable', 'email', 'max:150'],
            'agree' => ['accepted'],
        ], ['agree.accepted' => 'Please read and accept the booking terms.']);

        $player = DB::transaction(function () use ($session, $data) {
            $fresh = OpenPlaySession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            // Unpaid online sign-ups hold a place only until their hold ends.
            $taken = $fresh->players()
                ->where('status', '!=', 'cancelled')
                ->where(fn ($q) => $q->whereNull('hold_expires_at')->orWhere('hold_expires_at', '>', now()))
                ->count();

            if ($taken >= $fresh->max_players) {
                throw ValidationException::withMessages(['name' => 'This session is full.']);
            }

            do {
                $reference = 'OP-'.Str::upper(Str::random(6));
            } while (OpenPlayPlayer::query()->where('reference', $reference)->exists());

            return OpenPlayPlayer::create([
                'open_play_session_id' => $fresh->id,
                'reference' => $reference,
                'name' => $data['name'],
                'mobile' => $data['mobile'],
                'email' => $data['email'] ?? null,
                'source' => 'online',
                'status' => 'pending',
                'amount' => $fresh->fee,
                'queue_position' => ((int) $fresh->players()->max('queue_position')) + 1,
                'hold_expires_at' => now()->addMinutes(15),
            ]);
        });

        $own = session('own_players', []);
        $own[] = $player->reference;
        session(['own_players' => array_slice($own, -20)]);

        return redirect()->route('open-play.join.pay', $player->reference);
    }

    public function pay(OpenPlayPlayer $player, Xendit $xendit): View|RedirectResponse
    {
        $this->ensureOwn($player);

        if ($player->down_payment !== null) {
            return redirect()->route('open-play.join.done', $player->reference);
        }

        return view('customer.open-play-pay', [
            'player' => $player->load('session'),
            'down' => Booking::downPaymentFor($player->amount),
            'xendit' => $xendit->enabled(),
            'simulated' => (bool) config('services.payments.simulate'),
            'live' => $this->holdIsLive($player),
        ]);
    }

    public function checkout(OpenPlayPlayer $player, Xendit $xendit): RedirectResponse
    {
        $this->ensureOwn($player);
        abort_unless($xendit->enabled(), 404);

        if ($player->down_payment !== null) {
            return redirect()->route('open-play.join.done', $player->reference);
        }

        if (! $this->holdIsLive($player)) {
            return redirect()->route('open-play.join', $player->open_play_session_id)
                ->withErrors(['name' => 'Your 15-minute hold ended before payment. Please join again.']);
        }

        try {
            $checkout = $xendit->createOpenPlayInvoice($player);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['payment' => 'We could not reach Xendit. Please try again in a moment.']);
        }

        Payment::create([
            'open_play_player_id' => $player->id,
            'provider' => 'xendit',
            'amount' => Booking::downPaymentFor($player->amount),
            'status' => 'pending',
            'provider_reference' => $checkout['id'],
        ]);

        $player->update(['hold_expires_at' => now()->addMinutes(30)]);

        return redirect()->away($checkout['url']);
    }

    /** The payment simulator, for local use (PAYMENTS_SIMULATED). */
    public function paySimulated(Request $request, OpenPlayPlayer $player): RedirectResponse
    {
        $this->ensureOwn($player);
        abort_unless(config('services.payments.simulate'), 404);

        $data = $request->validate([
            'gcash_number' => ['required', 'string', 'max:20', CustomerBookingController::MOBILE_FORMAT],
        ]);

        $ok = DB::transaction(function () use ($player, $data) {
            $player = OpenPlayPlayer::query()->whereKey($player->id)->lockForUpdate()->first();

            if ($player->down_payment !== null) {
                return true;
            }

            if (! $this->holdIsLive($player)) {
                return false;
            }

            self::markDownPaid($player, 'gcash');
            Payment::create([
                'open_play_player_id' => $player->id,
                'provider' => 'simulated',
                'method' => 'gcash',
                'amount' => $player->down_payment,
                'status' => 'paid',
                'provider_reference' => 'gcash_'.$data['gcash_number'],
                'paid_at' => now(),
            ]);

            return true;
        });

        if (! $ok) {
            return redirect()->route('open-play.join', $player->open_play_session_id)
                ->withErrors(['name' => 'Your 15-minute hold ended before payment. Please join again.']);
        }

        return redirect()->route('open-play.join.done', $player->reference);
    }

    public function done(OpenPlayPlayer $player): View
    {
        $this->ensureOwn($player);
        abort_if($player->down_payment === null, 404);

        return view('customer.open-play-joined', ['player' => $player->load('session')]);
    }

    /** Record the down payment. The player stays "pending" until checked in at the counter. */
    public static function markDownPaid(OpenPlayPlayer $player, string $method): void
    {
        $player->update([
            'down_payment' => Booking::downPaymentFor($player->amount),
            'payment_method' => $method,
            'hold_expires_at' => null,
        ]);

        AuditLog::record('openplay.down_payment', $player, [
            'reference' => $player->reference,
            'amount' => (float) $player->down_payment,
            'method' => $method,
        ]);
    }

    private function joinable(OpenPlaySession $session): bool
    {
        return $session->status === 'open' && $session->session_date->gte(today());
    }

    private function holdIsLive(OpenPlayPlayer $player): bool
    {
        return $player->status === 'pending' && $player->hold_expires_at?->isFuture();
    }

    private function ensureOwn(OpenPlayPlayer $player): void
    {
        abort_unless($player->reference && in_array($player->reference, session('own_players', []), true), 404);
    }
}
