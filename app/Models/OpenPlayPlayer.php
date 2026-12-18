<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpenPlayPlayer extends Model
{
    protected $fillable = [
        'open_play_session_id',
        'name',
        'mobile',
        'email',
        'source',
        'status',
        'amount',
        'payment_method',
        'checked_in_at',
        'queue_position',
        'games_played',
        'reference',
        'down_payment',
        'hold_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'checked_in_at' => 'datetime',
            'queue_position' => 'integer',
            'games_played' => 'integer',
            'down_payment' => 'decimal:2',
            'hold_expires_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(OpenPlaySession::class, 'open_play_session_id');
    }

    /** Joined online and has not paid the down payment yet: not in the staff list. */
    public function awaitingOnlinePayment(): bool
    {
        return $this->source === 'online' && $this->down_payment === null;
    }

    /** What is left to pay at the counter. */
    public function balanceDue(): float
    {
        if ($this->status !== 'pending') {
            return 0.0;
        }

        return round((float) $this->amount - (float) ($this->down_payment ?? 0), 2);
    }
}
