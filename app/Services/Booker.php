<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * One place that creates a booking. The free check and the insert happen
 * inside one transaction, so two customers cannot take the same slot.
 */
class Booker
{
    public function __construct(private Availability $availability) {}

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
            // Every booking waits on this one row. The second request sees the
            // first booking after it commits, so the free check cannot pass twice.
            Setting::query()
                ->whereKey($this->availability->setting()->getKey())
                ->lockForUpdate()
                ->first();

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
}
