<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The one row lock that all court writes wait on.
 * Booking, walk-in and reschedule all use it, so two writes cannot
 * check the same free slot at once.
 */
class BookingLock
{
    /**
     * Take the lock. Call this inside a transaction.
     */
    public function hold(): void
    {
        Setting::query()
            ->whereKey(Setting::current()->getKey())
            ->lockForUpdate()
            ->first();
    }
}
