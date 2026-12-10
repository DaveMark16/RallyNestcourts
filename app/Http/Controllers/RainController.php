<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\CourtBlock;
use App\Models\Setting;
use App\Services\Availability;
use App\Services\Rescheduler;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rain day: find every booking hit by bad weather and move them all in one go.
 * Each moved booking gets the reschedule fee in the POS cart.
 */
class RainController extends Controller
{
    /** How far ahead we look for a free slot. */
    private const LOOK_AHEAD_DAYS = 14;

    /** Hours we try around the booked hour, in this order. */
    private const HOUR_OFFSETS = [0, 1, -1, 2, -2, 3, -3, 4, -4];

    /** How many free times we offer for one booking. */
    private const SUGGESTIONS_PER_BOOKING = 4;

    public function index(Request $request, Availability $availability): View
    {
        $setting = Setting::current();
        $openHour = (int) $setting->open_hour;
        $closeHour = (int) $setting->close_hour;

        $date = $this->readDate($request->input('date')) ?? today();

        $from = $this->readHour($request->input('from'))
            ?? ($date->isToday() ? min($closeHour - 1, max($openHour, (int) now()->format('G'))) : $openHour);
        $from = min(max($from, $openHour), $closeHour - 1);

        $to = $this->readHour($request->input('to')) ?? min($closeHour, $from + 3);
        $to = min(max($to, $from + 1), $closeHour);

        $courts = $availability->courts();
        $courtKey = is_string($request->input('court')) ? $request->input('court') : 'all';
        $courtId = ctype_digit($courtKey) ? (int) $courtKey : null;

        if ($courtId !== null && ! $courts->contains('id', $courtId)) {
            $courtId = null;
        }

        $rows = $this->affectedRows($date, $from, $to, $courtId, $courts, $availability);

        return view('rain.index', [
            'date' => $date,
            'from' => $from,
            'to' => $to,
            'courts' => $courts,
            'courtId' => $courtId,
            'rows' => $rows,
            'step' => $rows->isEmpty() ? 1 : 2,
            'hours' => $availability->hours(),
            'closeHour' => $closeHour,
            'fee' => (float) $setting->reschedule_fee,
            'courtText' => $courtId === null ? 'all courts' : ($courts->firstWhere('id', $courtId)?->name ?? 'all courts'),
        ]);
    }

    /**
     * Move the booking each row chose, then block the wet hours if asked.
     */
    public function move(Request $request, Rescheduler $rescheduler, Availability $availability): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'from' => ['required', 'integer', 'min:0', 'max:23'],
            'to' => ['required', 'integer', 'min:1', 'max:24'],
            'court' => ['required', 'string', 'max:10'],
            'block' => ['nullable', 'boolean'],
            'moves' => ['required', 'array', 'min:1'],
            'moves.*' => ['required', 'integer'],
            'slots' => ['required', 'array'],
            'slots.*' => ['required', 'string', 'max:40'],
        ], [
            'moves.required' => 'Tick at least one booking to move.',
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();
        $from = (int) $data['from'];
        $to = (int) $data['to'];
        $courtKey = (string) $data['court'];
        $courtId = ctype_digit($courtKey) ? (int) $courtKey : null;
        $block = (bool) ($data['block'] ?? false);

        $moved = 0;
        $courts = $availability->courts();

        DB::transaction(function () use ($request, $rescheduler, $availability, $data, $date, $from, $to, $courtId, $block, $courts, &$moved) {
            foreach (array_unique(array_map('intval', $data['moves'])) as $bookingId) {
                $booking = Booking::query()->with('court')->whereKey($bookingId)->lockForUpdate()->first();

                if (! $booking) {
                    throw ValidationException::withMessages(['moves' => 'One booking was not found. Find the affected bookings again.']);
                }

                if ($booking->status !== 'paid') {
                    throw ValidationException::withMessages(['moves' => 'Only paid bookings can be moved here.']);
                }

                if (! $this->isAffected($booking, $date, $from, $to, $courtId)) {
                    throw ValidationException::withMessages(['moves' => 'One booking is not inside the chosen date and hours. Find the affected bookings again.']);
                }

                $slot = $this->readSlot($data['slots'][$booking->id] ?? '');

                if (! $slot) {
                    throw ValidationException::withMessages(['slots' => 'Pick a free time for every booking you move.']);
                }

                [$slotDate, $slotCourtId, $slotHour] = $slot;

                if ($this->feeIsWaiting($booking)) {
                    throw ValidationException::withMessages(['moves' => 'Booking '.$booking->reference.' already has a reschedule fee waiting in the POS cart. Finish or remove that sale first.']);
                }

                $rescheduler->moveNow(
                    $booking,
                    $slotDate,
                    $slotHour,
                    'rain',
                    'Rain reschedule',
                    $request->user(),
                    $slotCourtId,
                );

                $this->addFeeToCart($booking);
                $moved++;
            }

            if ($block) {
                $hours = $to - $from;

                foreach ($courts as $court) {
                    if ($courtId !== null && $court->id !== $courtId) {
                        continue;
                    }

                    if (! $availability->isFree($court->id, $date, $from, $hours)) {
                        continue;
                    }

                    $created = CourtBlock::create([
                        'court_id' => $court->id,
                        'block_date' => $date->toDateString(),
                        'start_hour' => $from,
                        'hours' => $hours,
                        'reason' => 'Rain',
                        'created_by' => $request->user()->id,
                    ]);

                    AuditLog::record('court.blocked', $created, [
                        'court_id' => $created->court_id,
                        'date' => $created->block_date->toDateString(),
                        'start_hour' => $created->start_hour,
                        'hours' => $created->hours,
                        'reason' => $created->reason,
                    ]);
                }
            }
        });

        $fee = (float) Setting::current()->reschedule_fee;

        return redirect()
            ->route('rain.index', ['date' => $date->toDateString(), 'from' => $from, 'to' => $to, 'court' => $courtKey])
            ->with('status', $moved.' booking'.($moved === 1 ? '' : 's').' moved.'
                .($moved > 0 ? ' The ₱'.number_format($fee, 2).' fee for each is in the POS cart.' : '')
                .($block ? ' The wet hours are blocked.' : ''));
    }

    /**
     * The bookings that sit inside the wet hours, each with free times to move to.
     *
     * @param  Collection<int, Court>  $courts
     * @return Collection<int, array{booking: Booking, slots: list<array{value: string, label: string}>}>
     */
    private function affectedRows(Carbon $date, int $from, int $to, ?int $courtId, Collection $courts, Availability $availability): Collection
    {
        if ($courts->isEmpty()) {
            return collect();
        }

        $bookings = Booking::query()
            ->with('court')
            ->whereDate('booking_date', $date->toDateString())
            ->where('status', 'paid')
            ->when($courtId !== null, fn ($query) => $query->where('court_id', $courtId))
            ->orderBy('court_id')
            ->orderBy('start_hour')
            ->get()
            ->filter(fn (Booking $booking) => $booking->start_hour < $to
                && $booking->start_hour + $booking->hours > $from);

        $reserved = [];
        $rows = collect();

        foreach ($bookings as $booking) {
            $slots = $this->suggestions($booking, $courts, $reserved, $availability);

            if ($slots !== []) {
                $reserved[] = $slots[0]['slot'];
            }

            $rows->push(['booking' => $booking, 'slots' => $slots]);
        }

        return $rows;
    }

    /**
     * Free times for one booking: the next days, the same court first,
     * and the hours around the booked hour.
     *
     * @param  Collection<int, Court>  $courts
     * @param  list<array{date: string, court_id: int, hour: int, hours: int}>  $reserved
     * @return list<array{value: string, label: string, slot: array{date: string, court_id: int, hour: int, hours: int}}>
     */
    private function suggestions(Booking $booking, Collection $courts, array $reserved, Availability $availability): array
    {
        $ordered = $courts->sortBy(fn (Court $court) => $court->id === $booking->court_id ? 0 : 1)->values();
        $base = $booking->booking_date->copy()->startOfDay();
        $out = [];

        for ($day = 1; $day <= self::LOOK_AHEAD_DAYS; $day++) {
            $candidateDate = $base->copy()->addDays($day);

            foreach ($ordered as $court) {
                foreach (self::HOUR_OFFSETS as $offset) {
                    $hour = $booking->start_hour + $offset;

                    if (! $availability->isFree($court->id, $candidateDate, $hour, $booking->hours, $booking->id)) {
                        continue;
                    }

                    if ($this->clashes($reserved, $candidateDate, $court->id, $hour, $booking->hours)) {
                        continue;
                    }

                    $out[] = [
                        'value' => $candidateDate->toDateString().'|'.$court->id.'|'.$hour,
                        'label' => $candidateDate->format('D, j M').' · '.hour_label($hour).' · '.$court->name,
                        'slot' => [
                            'date' => $candidateDate->toDateString(),
                            'court_id' => $court->id,
                            'hour' => $hour,
                            'hours' => $booking->hours,
                        ],
                    ];

                    if (count($out) >= self::SUGGESTIONS_PER_BOOKING) {
                        return $out;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * True when a time we already gave to an earlier row would be used twice.
     *
     * @param  list<array{date: string, court_id: int, hour: int, hours: int}>  $reserved
     */
    private function clashes(array $reserved, Carbon $date, int $courtId, int $hour, int $hours): bool
    {
        foreach ($reserved as $slot) {
            if ($slot['court_id'] !== $courtId || $slot['date'] !== $date->toDateString()) {
                continue;
            }

            if ($hour < $slot['hour'] + $slot['hours'] && $slot['hour'] < $hour + $hours) {
                return true;
            }
        }

        return false;
    }

    private function isAffected(Booking $booking, Carbon $date, int $from, int $to, ?int $courtId): bool
    {
        return $booking->booking_date->isSameDay($date)
            && $booking->start_hour < $to
            && $booking->start_hour + $booking->hours > $from
            && ($courtId === null || $booking->court_id === $courtId);
    }

    /**
     * Read "2026-12-11|2|18" back into a date, a court and an hour.
     *
     * @return array{0: Carbon, 1: int, 2: int}|null
     */
    private function readSlot(string $value): ?array
    {
        $parts = explode('|', $value);

        if (count($parts) !== 3) {
            return null;
        }

        [$day, $courtId, $hour] = $parts;

        if (! Carbon::hasFormat($day, 'Y-m-d') || ! ctype_digit($courtId) || ! ctype_digit($hour)) {
            return null;
        }

        $date = Carbon::parse($day)->startOfDay();
        $hour = (int) $hour;

        if ($date->lt(today()) || $hour < 0 || $hour > 23) {
            return null;
        }

        return [$date, (int) $courtId, $hour];
    }

    private function readDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d')) {
            return null;
        }

        return Carbon::parse($value)->startOfDay();
    }

    private function readHour(mixed $value): ?int
    {
        if (! is_string($value) || ! ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * True when the POS cart already holds a reschedule fee for this booking.
     */
    private function feeIsWaiting(Booking $booking): bool
    {
        foreach (session('pos_cart', []) as $line) {
            if (($line['kind'] ?? null) === 'reschedule_fee'
                && (int) ($line['booking_id'] ?? 0) === $booking->id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Put the reschedule fee in the POS cart, so staff collect it at the counter.
     */
    private function addFeeToCart(Booking $booking): void
    {
        $fee = round((float) Setting::current()->reschedule_fee, 2);

        $cart = session('pos_cart', []);
        $cart[] = [
            'kind' => 'reschedule_fee',
            'item_id' => null,
            'booking_id' => $booking->id,
            'description' => 'Reschedule fee · '.$booking->reference,
            'quantity' => 1,
            'unit_price' => $fee,
        ];
        session(['pos_cart' => $cart]);
    }
}
