<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\OpenPlayPlayer;
use Illuminate\Console\Command;

class ExpireHolds extends Command
{
    protected $signature = 'bookings:expire-holds';

    protected $description = 'Mark pending bookings as cancelled when their hold has expired';

    public function handle(): int
    {
        // The slot is already free once the hold passes. This only keeps the
        // row honest, so reports and the audit trail show why it ended.
        $count = Booking::query()
            ->where('status', 'pending')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->update([
                'status' => 'cancelled',
                'updated_at' => now(),
            ]);

        // Online open play sign-ups that never paid their down payment.
        $count += OpenPlayPlayer::query()
            ->where('status', 'pending')
            ->whereNull('down_payment')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->update(['status' => 'cancelled', 'updated_at' => now()]);

        $this->info("Cancelled {$count} expired hold(s).");

        return self::SUCCESS;
    }
}
