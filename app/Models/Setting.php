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
        'registered_name',
        'tin',
        'business_address',
        'vat_registered',
        'invoice_permit',
    ];

    /** A TIN with or without dashes, with an optional 3 to 5 digit branch code. */
    public const TIN_FORMAT = 'regex:/^\d{3}-?\d{3}-?\d{3}(-?\d{3,5})?$/';

    protected function casts(): array
    {
        return [
            'court_rate' => 'decimal:2',
            'reschedule_fee' => 'decimal:2',
            'open_play_fee' => 'decimal:2',
            'open_hour' => 'integer',
            'close_hour' => 'integer',
            'vat_registered' => 'boolean',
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

    /**
     * Prices are VAT-inclusive. A VAT-registered seller shows the 12% VAT
     * apart on the invoice; a non-VAT seller shows no VAT line at all.
     *
     * @return array{vatable: float, vat: float}|null
     */
    public function vatBreakdown(float $total): ?array
    {
        if (! $this->vat_registered) {
            return null;
        }

        $vatable = round($total / 1.12, 2);

        return ['vatable' => $vatable, 'vat' => round($total - $vatable, 2)];
    }
}
