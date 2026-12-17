<?php

namespace App\Services;

use App\Models\Booking;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One place that creates a booking. The free check and the insert happen
 * inside one transaction, so two customers cannot take the same slot.
 */
class Booker
{
    public function __construct(private Availability $availability, private BookingLock $lock) {}

    /**
     * Create the booking only when the whole range is still free.
     *
     * @param  array<string, mixed>  $attributes  customer name, mobile, source, status, amount, ...
     * @return Booking|null null when the slot is not free
     */
    public function create(
        int $courtId,
        CarbonInterface $date,
        int $startHour,
        int $hours,
        array $attributes,
        string $referencePrefix,
    ): ?Booking {
        return DB::transaction(function () use ($courtId, $date, $startHour, $hours, $attributes, $referencePrefix) {
            $this->lock->hold();

            if (! $this->availability->isFree($courtId, $date, $startHour, $hours)) {
                return null;
            }

            return Booking::create($attributes + [
                'reference' => Booking::nextReference($referencePrefix),
                'court_id' => $courtId,
                'booking_date' => $date->toDateString(),
                'start_hour' => $startHour,
                'hours' => $hours,
            ]);
        });
    }

    /**
     * Create several bookings on one day in one go: all of them or none.
     * Each run is one court and back-to-back hours, priced on its own.
     * They share the first booking's reference as group_reference.
     *
     * @param  list<array{court_id: int, start_hour: int, hours: int}>  $runs
     * @param  array<string, mixed>  $attributes  shared customer fields, without amount
     * @return Collection<int, Booking>|null null when any run is not free
     */
    public function createGroup(CarbonInterface $date, array $runs, array $attributes, string $referencePrefix): ?Collection
    {
        return DB::transaction(function () use ($date, $runs, $attributes, $referencePrefix) {
            $this->lock->hold();

            foreach ($runs as $run) {
                if (! $this->availability->isFree($run['court_id'], $date, $run['start_hour'], $run['hours'])) {
                    return null;
                }
            }

            $group = null;
            $bookings = collect();

            foreach ($runs as $run) {
                $reference = Booking::nextReference($referencePrefix);
                $group ??= count($runs) > 1 ? $reference : null;

                $bookings->push(Booking::create($attributes + [
                    'reference' => $reference,
                    'group_reference' => $group,
                    'court_id' => $run['court_id'],
                    'booking_date' => $date->toDateString(),
                    'start_hour' => $run['start_hour'],
                    'hours' => $run['hours'],
                    'amount' => $this->availability->priceFor($run['hours']),
                ]));
            }

            return $bookings;
        });
    }
}
