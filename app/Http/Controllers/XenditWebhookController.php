<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\OpenPlayPlayer;
use App\Models\Payment;
use App\Services\Availability;
use App\Services\BookingLock;
use App\Services\Xendit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Xendit calls this when an invoice changes. This is the only place that
 * marks an online booking paid when the real gateway is on.
 */
class XenditWebhookController extends Controller
{
    public function __invoke(Request $request, Xendit $xendit, Availability $availability, BookingLock $lock): Response
    {
        if (! $xendit->validToken($request->header('x-callback-token'))) {
            return response('Invalid token', 401);
        }

        if (! in_array($request->input('status'), ['PAID', 'SETTLED'], true)) {
            return response('Ignored', 200);
        }

        $invoiceId = text_input($request, 'id');
        $method = substr(strtolower((string) ($request->input('payment_channel') ?: $request->input('payment_method') ?: 'xendit')), 0, 20);
        $amount = round((float) ($request->input('paid_amount') ?? $request->input('amount', 0)), 2);

        $paid = DB::transaction(function () use ($invoiceId, $method, $amount, $availability, $lock) {
            $lock->hold();

            $payment = Payment::query()
                ->where('provider', 'xendit')
                ->where('provider_reference', $invoiceId)
                ->lockForUpdate()
                ->first();

            if ($payment && $payment->status !== 'paid' && $payment->open_play_player_id) {
                self::openPlayPaid($payment, $invoiceId, $method, $amount);

                return;
            }

            // Unknown invoice, or a repeat delivery (PAID then SETTLED) we already handled.
            if (! $payment || $payment->status === 'paid' || ! $payment->booking_id) {
                return;
            }

            $booking = Booking::query()->whereKey($payment->booking_id)->first();
            // Every booking paid by this invoice: one, or a group made in one checkout.
            $group = $booking?->group(lock: true) ?? collect();

            // Xendit fixes the invoice amount, so less than the booking means a tampered or partial payment.
            if ($amount > 0 && $amount < round((float) $payment->amount, 2)) {
                AuditLog::record('booking.payment_short', $booking ?? $payment, [
                    'reference' => $booking?->reference,
                    'invoice' => $invoiceId,
                    'amount' => $amount,
                    'expected' => (float) $payment->amount,
                    'note' => 'Paid less than the down payment. Check this invoice in Xendit.',
                ]);

                return;
            }

            $payment->update([
                'status' => 'paid',
                'method' => $method,
                'amount' => $amount ?: $payment->amount,
                'paid_at' => now(),
            ]);

            if ($group->isNotEmpty() && $group->every(fn (Booking $one) => $one->status === 'paid')) {
                AuditLog::record('booking.paid_twice', $booking, [
                    'reference' => $booking->reference,
                    'invoice' => $invoiceId,
                    'amount' => $amount,
                    'note' => 'Booking was already paid. Refund this payment in Xendit.',
                ]);

                return;
            }

            // The hold may have run out while the customer paid. Keep the
            // bookings only if nobody else has taken any of the slots since:
            // all of them or none, since the customer paid for all.
            $slotsStillOurs = $group->isNotEmpty() && $group->every(
                fn (Booking $one) => in_array($one->status, ['pending', 'cancelled'], true)
                    && $availability->isFree($one->court_id, $one->booking_date, $one->start_hour, $one->hours, $one->id)
            );

            if (! $slotsStillOurs) {
                AuditLog::record('booking.payment_conflict', $booking ?? $payment, [
                    'reference' => $booking?->reference,
                    'invoice' => $invoiceId,
                    'amount' => $amount,
                    'note' => 'Paid after the slot was taken. Refund this payment in Xendit.',
                ]);

                return;
            }

            foreach ($group as $one) {
                $one->update([
                    'status' => 'paid',
                    'payment_method' => $method,
                    'paid_at' => now(),
                    'hold_expires_at' => null,
                    'down_payment' => Booking::downPaymentFor($one->amount),
                ]);

                AuditLog::record('booking.paid', $one, [
                    'reference' => $one->reference,
                    'amount' => Booking::downPaymentFor($one->amount),
                    'provider' => 'xendit',
                    'method' => $method,
                ]);
            }

            return Booking::issueInvoice($group) ? $booking->refresh() : null;
        });

        // After the commit, so a slow or failed email never undoes the payment.
        $paid?->emailInvoice();

        return response('OK', 200);
    }

    /** An open play down payment. The place is kept even if the hold ran out, unless the player was cancelled. */
    private static function openPlayPaid(Payment $payment, string $invoiceId, string $method, float $amount): void
    {
        $player = OpenPlayPlayer::query()->whereKey($payment->open_play_player_id)->lockForUpdate()->first();

        if ($amount > 0 && $amount < round((float) $payment->amount, 2)) {
            AuditLog::record('openplay.payment_short', $player ?? $payment, [
                'invoice' => $invoiceId, 'amount' => $amount, 'expected' => (float) $payment->amount,
                'note' => 'Paid less than the down payment. Check this invoice in Xendit.',
            ]);

            return;
        }

        $payment->update(['status' => 'paid', 'method' => $method, 'amount' => $amount ?: $payment->amount, 'paid_at' => now()]);

        if (! $player || $player->down_payment !== null || $player->session?->status !== 'open') {
            AuditLog::record('openplay.payment_conflict', $player ?? $payment, [
                'invoice' => $invoiceId, 'amount' => $amount,
                'note' => 'Paid for a closed session or twice. Refund this payment in Xendit.',
            ]);

            return;
        }

        // A late payment after the hold expired still keeps the place.
        $player->status = 'pending';
        OpenPlayJoinController::markDownPaid($player, $method);
    }
}
