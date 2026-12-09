<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $fillable = [
        'reference',
        'customer_name',
        'customer_mobile',
        'customer_email',
        'court_id',
        'booking_date',
        'start_hour',
        'hours',
        'source',
        'status',
        'amount',
        'payment_method',
        'paid_at',
        'hold_expires_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'start_hour' => 'integer',
            'hours' => 'integer',
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'hold_expires_at' => 'datetime',
        ];
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(RescheduleRequest::class);
    }

    public function endsAtHour(): int
    {
        return $this->start_hour + $this->hours;
    }

    public function coversHour(int $hour): bool
    {
        return $hour >= $this->start_hour && $hour < $this->endsAtHour();
    }

    /**
     * A short reference the staff can read out loud, for example W-0316.
     */
    public static function nextReference(string $prefix): string
    {
        $next = (int) static::query()->max('id') + 1;

        do {
            $reference = $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (static::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
