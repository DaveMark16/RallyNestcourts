<?php

namespace App\Models;

use App\Mail\InvoiceMail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Mail;
use Throwable;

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
        'down_payment',
        'balance_paid_at',
    ];

    /** Online bookings pay this share now, non-refundable; the rest at the counter. */
    public const DOWN_PAYMENT_SHARE = 0.5;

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
            'down_payment' => 'decimal:2',
            'balance_paid_at' => 'datetime',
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
     * @return bool true when a new number was given
     */
    public static function issueInvoice(Collection $group): bool
    {
        if ($group->isEmpty() || $group->contains(fn (Booking $one) => $one->invoice_seq)) {
            return false;
        }

        $seq = (int) static::query()->max('invoice_seq') + 1;

        static::query()->whereKey($group->modelKeys())->update(['invoice_seq' => $seq]);
        $group->each(fn (Booking $one) => $one->invoice_seq = $seq);

        return true;
    }

    /**
     * Email the invoice to the customer. Call after the payment's transaction
     * commits. A mail failure is logged and must not undo the payment.
     */
    public function emailInvoice(): void
    {
        if (! $this->customer_email || ! $this->invoice_seq) {
            return;
        }

        try {
            Mail::to($this->customer_email)->send(new InvoiceMail($this));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Online invoices run in their own series, apart from the counter's S- numbers. */
    public function invoiceNo(): ?string
    {
        return $this->invoice_seq ? 'OI-'.str_pad((string) $this->invoice_seq, 6, '0', STR_PAD_LEFT) : null;
    }

    /** The down payment for one booking amount. Each booking of a group is rounded on its own, so the sum always matches. */
    public static function downPaymentFor(float|string $amount): float
    {
        return round((float) $amount * self::DOWN_PAYMENT_SHARE, 2);
    }

    /** What a group's online checkout charges. */
    public static function downPaymentTotal(iterable $group): float
    {
        return round(collect($group)->sum(fn (Booking $one) => self::downPaymentFor($one->amount)), 2);
    }

    /** What is still owed at the counter: zero once collected, and for bookings paid in full. */
    public function balanceDue(): float
    {
        if ($this->status !== 'paid' || $this->down_payment === null || $this->balance_paid_at) {
            return 0.0;
        }

        return round((float) $this->amount - (float) $this->down_payment, 2);
    }

    /** Money the business has received for this booking so far. */
    public function amountReceived(): float
    {
        return round((float) $this->amount - $this->balanceDue(), 2);
    }
}
