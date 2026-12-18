<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\OpenPlaySession;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Availability;
use App\Services\Booker;
use App\Services\BookingLock;
use App\Services\Xendit;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerBookingController extends Controller
{
    /** 7 to 15 digits, an optional leading +, single spaces or dashes between digits: 09XX XXX XXXX or +63 9XX XXX XXXX. */
    public const MOBILE_FORMAT = 'regex:/^\\+?[0-9](?:[ \\-]?[0-9]){6,14}$/';

    /** No control characters (line breaks, tabs, null bytes) in a name. */
    public const NAME_FORMAT = 'not_regex:/[\\x00-\\x1F\\x7F]/';

    /** Most court hours one visitor (IP) can hold unpaid in HOLD_WINDOW seconds, so nobody can lock up the venue. */
    public const MAX_HELD_HOURS = 12;

    public const HOLD_WINDOW = 15 * 60;

    /** Most hours one customer can hold in one checkout, across courts. */
    public const MAX_HOURS = 6;

    /** How far ahead a customer can book or ask to move a booking. */
    public const LAST_BOOKABLE = 'today +90 days';

    public function home(Availability $availability): View
    {
        return view('customer.home', [
            'setting' => $availability->setting(),
            'courts' => $availability->courts(),
        ]);
    }

    /**
     * The customer taps free hours to pick them, on any court, and taps again
     * to drop one. The picks travel in the URL (slots=1-18,1-19,2-21), so the
     * page needs no JavaScript.
     */
    public function slots(Request $request, Availability $availability): View
    {
        $date = $this->dateFrom($request);

        $data = $availability->forDate($date);

        // Quietly drop picks that are no longer free, or past the cap.
        $picks = array_slice(array_values(array_filter(
            self::picks($request),
            fn (array $pick) => ($data['grid'][$pick[0]][$pick[1]]['state'] ?? null) === 'free',
        )), 0, self::MAX_HOURS);

        return view('customer.slots', [
            'date' => $date,
            'courts' => $data['courts'],
            'hours' => $data['hours'],
            'grid' => $data['grid'],
            'picks' => $picks,
            'runs' => self::runs($picks),
            'maxHours' => self::MAX_HOURS,
            'total' => $availability->priceFor(count($picks)),
            'setting' => $availability->setting(),
            'days' => collect(range(0, 6))->map(fn (int $offset) => today()->addDays($offset)),
        ]);
    }

    public function details(Request $request, Availability $availability): View|RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.self::LAST_BOOKABLE],
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();
        $runs = $this->validatedRuns($request);

        foreach ($runs as $run) {
            if (! $availability->isFree($run['court_id'], $date, $run['start_hour'], $run['hours'])) {
                return redirect()
                    ->route('booking.slots', ['date' => $date->toDateString()])
                    ->withErrors(['slot' => 'That slot is no longer free. Please pick another one.']);
            }
        }

        $courts = Court::query()->whereIn('id', array_column($runs, 'court_id'))->get()->keyBy('id');
        $hours = array_sum(array_column($runs, 'hours'));

        return view('customer.details', [
            'date' => $date,
            'runs' => array_map(fn (array $run) => $run + ['court' => $courts[$run['court_id']]], $runs),
            'slots' => self::slotsParam($runs),
            'hours' => $hours,
            'setting' => $availability->setting(),
            'total' => $availability->priceFor($hours),
        ]);
    }

    /**
     * The booking starts as pending and holds its slot for 15 minutes.
     * The customer then pays on the payment page.
     */
    public function store(Request $request, Availability $availability, Booker $booker): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.self::LAST_BOOKABLE],
            'name' => ['required', 'string', 'max:100', self::NAME_FORMAT],
            'mobile' => ['required', 'string', 'max:20', self::MOBILE_FORMAT],
            'email' => ['nullable', 'email', 'max:150'],
            // Only for a customer who needs a business invoice (BIR: buyer's TIN and address).
            'buyer_tin' => ['nullable', 'string', 'max:20', Setting::TIN_FORMAT, 'required_with:buyer_address'],
            'buyer_address' => ['nullable', 'string', 'max:255', 'required_with:buyer_tin'],
            'agree' => ['accepted'],
        ], [
            'buyer_tin.regex' => 'Enter the TIN as 000-000-000 or 000-000-000-00000.',
            'buyer_tin.required_with' => 'Add the TIN too, or clear the business address.',
            'buyer_address.required_with' => 'Add the registered address too, or clear the TIN.',
            'agree.accepted' => 'Please read and accept the booking terms.',
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();
        $runs = $this->validatedRuns($request);
        $hours = array_sum(array_column($runs, 'hours'));

        $holdKey = 'booking-holds:'.$request->ip();

        if (RateLimiter::attempts($holdKey) + $hours > self::MAX_HELD_HOURS) {
            throw ValidationException::withMessages([
                'slot' => 'You already have many unpaid hours on hold. Please pay for them or try again in 15 minutes.',
            ]);
        }

        $bookings = $booker->createGroup(
            $date,
            $runs,
            [
                'customer_name' => $data['name'],
                'customer_mobile' => $data['mobile'],
                'customer_email' => $data['email'] ?? null,
                'buyer_tin' => $data['buyer_tin'] ?? null,
                'buyer_address' => $data['buyer_address'] ?? null,
                'source' => 'online',
                'status' => 'pending',
                'hold_expires_at' => now()->addMinutes(15),
            ],
            'RN',
        );

        if (! $bookings) {
            return back()
                ->withInput()
                ->withErrors(['slot' => 'That slot was just booked. Please pick another time.']);
        }

        foreach ($bookings as $one) {
            AuditLog::record('booking.created', $one, [
                'reference' => $one->reference,
                'group_reference' => $one->group_reference,
                'court_id' => $one->court_id,
                'date' => $one->booking_date->toDateString(),
                'start_hour' => $one->start_hour,
                'hours' => $one->hours,
                'amount' => (float) $one->amount,
            ]);
        }

        RateLimiter::increment($holdKey, self::HOLD_WINDOW, $hours);

        // The first booking stands for the group on the pay and confirmed pages.
        $booking = $bookings->first();

        self::rememberOwnBooking($booking);

        return redirect()->route('booking.pay', $booking->reference);
    }

    /**
     * The payment page: Xendit when its key is set, otherwise the simulator
     * for local use (PAYMENTS_SIMULATED).
     */
    public function pay(Booking $booking, Xendit $xendit): View|RedirectResponse
    {
        $this->ensureOwnBooking($booking);

        if ($booking->status === 'paid') {
            return redirect()->route('booking.confirmed', $booking->reference);
        }

        return view('customer.pay', [
            'booking' => $booking,
            'group' => $booking->group()->load('court'),
            'xendit' => $xendit->enabled(),
            'simulated' => (bool) config('services.payments.simulate'),
            'checkoutStarted' => $booking->payments()->where('status', 'pending')->exists(),
        ]);
    }

    /**
     * Send the customer to Xendit's invoice page. The booking becomes paid
     * when Xendit's callback arrives, not when the customer returns.
     */
    public function checkout(Booking $booking, Xendit $xendit): RedirectResponse
    {
        $this->ensureOwnBooking($booking);

        abort_unless($xendit->enabled(), 404);

        if ($booking->status === 'paid') {
            return redirect()->route('booking.confirmed', $booking->reference);
        }

        $group = $booking->group();

        if (! self::holdIsLive($group)) {
            return redirect()
                ->route('booking.slots', ['date' => $booking->booking_date->toDateString()])
                ->withErrors(['slot' => 'Your 15-minute hold ended before payment. Please book the slot again.']);
        }

        try {
            $checkout = $xendit->createInvoice($booking, $group);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['payment' => 'We could not reach Xendit. Please try again in a moment.']);
        }

        Payment::create([
            'booking_id' => $booking->id,
            'provider' => 'xendit',
            'amount' => Booking::downPaymentTotal($group),
            'status' => 'pending',
            'provider_reference' => $checkout['id'],
        ]);

        // Give the customer time to finish on Xendit's page.
        Booking::query()->whereKey($group->modelKeys())->update(['hold_expires_at' => now()->addMinutes(30)]);

        return redirect()->away($checkout['url']);
    }

    /**
     * Marks the booking paid, the way the gateway callback would.
     */
    public function payConfirm(Booking $booking): RedirectResponse
    {
        return $this->markPaid($booking, 'gcash', 'pay_'.Str::random(24));
    }

    /**
     * Marks the booking paid after the customer enters a GCash number.
     */
    public function payGcash(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'gcash_number' => ['required', 'string', 'max:20', self::MOBILE_FORMAT],
        ]);

        return $this->markPaid($booking, 'gcash', 'gcash_'.$data['gcash_number']);
    }

    /**
     * Marks the booking paid after the customer fills in the bank transfer
     * details. The bank transfer is simulated, like the GCash step.
     */
    public function payBank(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:50'],
            'reference_number' => ['required', 'string', 'max:50'],
        ]);

        return $this->markPaid($booking, 'bank_transfer', 'bank_'.$data['reference_number']);
    }

    /**
     * Mark a held booking paid. Only the customer who made the booking may
     * pay, only while the simulator is on, and only while the hold is live:
     * once the hold ends the slot may belong to someone else.
     */
    private function markPaid(Booking $booking, string $method, string $providerReference): RedirectResponse
    {
        $this->ensureOwnBooking($booking);

        abort_unless(config('services.payments.simulate'), 404);

        $issued = false;
        $paid = DB::transaction(function () use ($booking, $method, $providerReference, &$issued) {
            // The invoice number below must not be taken twice.
            app(BookingLock::class)->hold();
            $group = $booking->group(lock: true);

            if ($group->every(fn (Booking $one) => $one->status === 'paid')) {
                return true;
            }

            if (! self::holdIsLive($group)) {
                return false;
            }

            foreach ($group as $one) {
                $one->update([
                    'status' => 'paid',
                    'payment_method' => $method,
                    'paid_at' => now(),
                    'hold_expires_at' => null,
                    'down_payment' => Booking::downPaymentFor($one->amount),
                ]);

                AuditLog::record('booking.paid', $one, [
                    'reference' => $one->reference,
                    'amount' => Booking::downPaymentFor($one->amount),
                    'provider' => 'simulated',
                ]);
            }

            Payment::create([
                'booking_id' => $booking->id,
                'provider' => 'simulated',
                'method' => $method,
                'amount' => Booking::downPaymentTotal($group),
                'status' => 'paid',
                'provider_reference' => $providerReference,
                'paid_at' => now(),
            ]);

            $issued = Booking::issueInvoice($group);

            return true;
        });

        if (! $paid) {
            return redirect()
                ->route('booking.slots', ['date' => $booking->booking_date->toDateString()])
                ->withErrors(['slot' => 'Your 15-minute hold ended before payment. Please book the slot again.']);
        }

        if ($issued) {
            $booking->refresh()->emailInvoice();
        }

        return redirect()->route('booking.confirmed', $booking->reference);
    }

    public function confirmed(Booking $booking): View
    {
        $this->ensureOwnBooking($booking);

        // Keep the reference on this phone, so the customer does not have to
        // type it again on the "Find my booking" page.
        session(['last_booking' => [
            'reference' => $booking->reference,
            'mobile' => $booking->customer_mobile,
        ]]);

        return view('customer.confirmed', [
            'booking' => $booking,
            'setting' => Setting::current(),
            'group' => $booking->group()->load('court'),
        ]);
    }

    /**
     * The open play sessions a customer can join at the counter.
     */
    public function openPlay(Availability $availability): View
    {
        return view('customer.open-play', [
            'setting' => $availability->setting(),
            'sessions' => OpenPlaySession::query()
                ->where('status', 'open')
                ->whereDate('session_date', '>=', today())
                ->with('courts')
                ->orderBy('session_date')
                ->orderBy('start_hour')
                ->limit(10)
                ->get(),
        ]);
    }

    public function findForm(): View
    {
        return view('customer.find', [
            'booking' => null,
            'searched' => false,
            'setting' => Setting::current(),
            'reference' => session('last_booking.reference'),
            'mobile' => session('last_booking.mobile'),
        ]);
    }

    public function find(Request $request): View
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'mobile' => ['required', 'string', 'max:20'],
        ]);

        $reference = trim($data['reference']);
        $mobile = $data['mobile'];

        // Reference and mobile together: a mobile number alone would list a stranger's bookings.
        $booking = Booking::query()
            ->with('court')
            ->whereRaw('upper(reference) = ?', [strtoupper($reference)])
            ->where('customer_mobile', $mobile)
            ->first();

        if ($booking) {
            self::rememberOwnBooking($booking);
        }

        return view('customer.find', [
            'booking' => $booking,
            'searched' => true,
            'setting' => Setting::current(),
            'reference' => $reference,
            'mobile' => $mobile,
        ]);
    }

    /**
     * Bookings this browser made or proved it owns (reference and mobile).
     * Pages keyed only by the reference check this list, so a guessed
     * reference shows nothing.
     */
    public static function rememberOwnBooking(Booking $booking): void
    {
        $own = session('own_bookings', []);

        if (! in_array($booking->reference, $own, true)) {
            $own[] = $booking->reference;
            session(['own_bookings' => array_slice($own, -20)]);
        }
    }

    public static function ensureOwnBooking(Booking $booking): void
    {
        abort_unless(in_array($booking->reference, session('own_bookings', []), true), 404);
    }

    /**
     * True while every booking of the group is pending and still held.
     *
     * @param  iterable<Booking>  $group
     */
    public static function holdIsLive(iterable $group): bool
    {
        foreach ($group as $one) {
            if ($one->status !== 'pending' || ($one->hold_expires_at && $one->hold_expires_at->isPast())) {
                return false;
            }
        }

        return true;
    }

    /**
     * The hours picked, as [court id, hour] pairs sorted by court then hour.
     * Read from slots=1-18,1-19,2-21, or from the older single-range fields
     * court_id, start_hour and hours.
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function picks(Request $request): array
    {
        $picks = [];

        if ($request->filled('slots')) {
            foreach (explode(',', text_input($request, 'slots')) as $pair) {
                if (preg_match('/^(\d{1,9})-(\d{1,2})$/', trim($pair), $m)) {
                    $picks[$m[1].'-'.$m[2]] = [(int) $m[1], (int) $m[2]];
                }
            }
        } elseif ($request->filled(['court_id', 'start_hour', 'hours'])) {
            $start = (int) $request->input('start_hour');
            $hours = min(24, max(0, (int) $request->input('hours')));

            for ($h = $start; $h < $start + $hours; $h++) {
                $picks[] = [(int) $request->input('court_id'), $h];
            }
        }

        $picks = array_values($picks);
        usort($picks, fn (array $a, array $b) => $a <=> $b);

        return $picks;
    }

    /**
     * Join picks into runs: one court and back-to-back hours each.
     *
     * @param  list<array{0: int, 1: int}>  $picks  sorted, as picks() returns them
     * @return list<array{court_id: int, start_hour: int, hours: int}>
     */
    public static function runs(array $picks): array
    {
        $runs = [];

        foreach ($picks as [$court, $hour]) {
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last]['court_id'] === $court
                && $runs[$last]['start_hour'] + $runs[$last]['hours'] === $hour) {
                $runs[$last]['hours']++;
            } else {
                $runs[] = ['court_id' => $court, 'start_hour' => $hour, 'hours' => 1];
            }
        }

        return $runs;
    }

    /**
     * @param  list<array{court_id: int, start_hour: int, hours: int}>  $runs
     */
    public static function slotsParam(array $runs): string
    {
        $pairs = [];

        foreach ($runs as $run) {
            for ($h = $run['start_hour']; $h < $run['start_hour'] + $run['hours']; $h++) {
                $pairs[] = $run['court_id'].'-'.$h;
            }
        }

        return implode(',', $pairs);
    }

    /**
     * The picked runs, or a "slot" validation error: at least one hour, at
     * most MAX_HOURS, real hours, and courts that exist and take bookings.
     *
     * @return list<array{court_id: int, start_hour: int, hours: int}>
     */
    private function validatedRuns(Request $request): array
    {
        $picks = self::picks($request);
        $courtIds = array_values(array_unique(array_column($picks, 0)));

        $message = match (true) {
            $picks === [] => 'Please pick at least one hour.',
            count($picks) > self::MAX_HOURS => 'You can book up to '.self::MAX_HOURS.' hours at once.',
            max(array_column($picks, 1)) > 23 => 'Please pick another time.',
            Court::query()->where('is_active', true)->whereIn('id', $courtIds)->count() !== count($courtIds) => 'Please pick another court.',
            default => null,
        };

        if ($message) {
            throw ValidationException::withMessages(['slot' => $message]);
        }

        return self::runs($picks);
    }

    /**
     * Read a Y-m-d date from the URL, or fall back to today.
     */
    private function dateFrom(Request $request): Carbon
    {
        $value = text_input($request, 'date');

        if ($value !== '' && Carbon::hasFormat($value, 'Y-m-d')) {
            return Carbon::parse($value)->startOfDay();
        }

        return today();
    }

    public function policy(Availability $availability): View
    {
        return view('customer.policy', [
            'setting' => $availability->setting(),
        ]);
    }
}
