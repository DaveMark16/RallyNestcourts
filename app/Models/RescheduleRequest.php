<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RescheduleRequest extends Model
{
    protected $fillable = [
        'booking_id',
        'court_id',
        'requested_date',
        'requested_start_hour',
        'requested_hours',
        'reason',
        'status',
        'staff_note',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'requested_start_hour' => 'integer',
            'requested_hours' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * The reasons the screens offer. The database accepts only these three.
     *
     * @return array<string, string>
     */
    public static function reasons(): array
    {
        return [
            'rain' => 'Rain or wet court',
            'schedule_conflict' => 'Schedule conflict',
            'other' => 'Other',
        ];
    }

    public static function reasonLabel(string $reason): string
    {
        return static::reasons()[$reason] ?? ucfirst(str_replace('_', ' ', $reason));
    }

    /** @param Builder<self> $query */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }
}
