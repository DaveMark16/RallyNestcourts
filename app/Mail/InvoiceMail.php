<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceMail extends Mailable
{
    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'RallyNest invoice '.$this->booking->invoiceNo().' · booking '.$this->booking->reference);
    }

    public function content(): Content
    {
        $group = $this->booking->group()->load('court');
        $setting = Setting::current();
        // What was paid online: the down payment, or the full amount for older bookings.
        $total = (float) $group->sum(fn (Booking $one) => $one->down_payment ?? $one->amount);
        $balance = (float) $group->sum(fn (Booking $one) => $one->balanceDue());

        return new Content(view: 'emails.invoice', with: [
            'booking' => $this->booking,
            'group' => $group,
            'setting' => $setting,
            'total' => $total,
            'balance' => $balance,
            'vat' => $setting->vatBreakdown($total),
            'rate' => (float) $setting->court_rate,
        ]);
    }
}
