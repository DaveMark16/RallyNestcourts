<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpenPlaySession extends Model
{
    protected $fillable = [
        'session_date',
        'start_hour',
        'hours',
        'fee',
        'max_players',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'start_hour' => 'integer',
            'hours' => 'integer',
            'fee' => 'decimal:2',
            'max_players' => 'integer',
        ];
    }

    public function courts(): BelongsToMany
    {
        return $this->belongsToMany(Court::class, 'open_play_session_courts', 'open_play_session_id', 'court_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(OpenPlayPlayer::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(OpenPlayGame::class, 'open_play_session_id');
    }
}
