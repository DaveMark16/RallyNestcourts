<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'receipt_no',
        'source',
        'booking_id',
        'subtotal',
        'total',
        'payment_method',
        'amount_received',
        'change_due',
        'ewallet_ref',
        'sold_by',
        'sold_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_due' => 'decimal:2',
            'sold_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    public static function nextReceiptNo(): string
    {
        $next = (int) static::query()->max('id') + 1;

        do {
            $receipt = 'S-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while (static::query()->where('receipt_no', $receipt)->exists());

        return $receipt;
    }
}
