<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $fillable = [
        'reference',
        'group_reference',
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
        'invoice_seq',
        'buyer_tin',
        'buyer_address',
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
            'invoice_seq' => 'integer',
        ];
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(RescheduleRequest::class);
    }

    /**
     * This booking and the others made in the same checkout, which share one
     * payment. A booking made on its own is a group of one.
     *
     * @return Collection<int, Booking>
     */
    public function group(bool $lock = false): Collection
    {
        if (! $this->group_reference) {
            return $lock
                ? static::query()->whereKey($this->getKey())->lockForUpdate()->get()
                : new Collection([$this]);
        }

        return static::query()
            ->where('group_reference', $this->group_reference)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('court_id')
            ->orderBy('start_hour')
            ->get();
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
     * A short reference the staff can read out loud, for example RN-K7QM4P.
     * It is random, because the customer pages are opened by reference.
     * No 0/O or 1/I, so it reads out loud without mix-ups.
     */
    public static function nextReference(string $prefix): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = $prefix.'-'.$code;
        } while (static::query()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * Give a paid group the next online invoice number, once. Call this inside
     * the transaction that holds BookingLock, so two payments cannot take the
     * same number.
     *
     * @param  Collection<int, Booking>  $group
     */
    public static function issueInvoice(Collection $group): void
    {
        if ($group->isEmpty() || $group->contains(fn (Booking $one) => $one->invoice_seq)) {
            return;
        }

        $seq = (int) static::query()->max('invoice_seq') + 1;

        static::query()->whereKey($group->modelKeys())->update(['invoice_seq' => $seq]);
        $group->each(fn (Booking $one) => $one->invoice_seq = $seq);
    }

    /** Online invoices run in their own series, apart from the counter's S- numbers. */
    public function invoiceNo(): ?string
    {
        return $this->invoice_seq ? 'OI-'.str_pad((string) $this->invoice_seq, 6, '0', STR_PAD_LEFT) : null;
    }
}
