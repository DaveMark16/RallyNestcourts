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
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'checked_in_at' => 'datetime',
            'queue_position' => 'integer',
            'games_played' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(OpenPlaySession::class, 'open_play_session_id');
    }
}
