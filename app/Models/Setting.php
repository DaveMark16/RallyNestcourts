<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'court_rate',
        'reschedule_fee',
        'open_play_fee',
        'open_hour',
        'close_hour',
    ];

    protected function casts(): array
    {
        return [
            'court_rate' => 'decimal:2',
            'reschedule_fee' => 'decimal:2',
            'open_play_fee' => 'decimal:2',
            'open_hour' => 'integer',
            'close_hour' => 'integer',
        ];
    }

    /**
     * The rates and hours of the business. RallyNest keeps one row.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'court_rate' => 300,
            'reschedule_fee' => 100,
            'open_play_fee' => 150,
            'open_hour' => 5,
            'close_hour' => 24,
        ]);
    }
}
