<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\OpenPlayPlayer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Xendit hosted invoice. The customer pays on Xendit's page, and Xendit's
 * invoice callback marks the booking paid.
 */
class Xendit
{
    public function enabled(): bool
    {
        return (string) config('services.xendit.secret_key') !== '';
    }

    /**
     * Create one invoice for the booking and the others booked with it.
     *
     * @param  Collection<int, Booking>|null  $group  defaults to $booking->group()
     * @return array{id: string, url: string}
     */
    public function createInvoice(Booking $booking, ?Collection $group = null): array
    {
        $group = ($group ?? $booking->group())->loadMissing('court');

        $body = [
            // Unique per attempt, so a customer can start a second checkout.
            'external_id' => $booking->reference.'-'.Str::lower(Str::random(6)),
            'amount' => Booking::downPaymentTotal($group),
            'currency' => 'PHP',
            'description' => '50% non-refundable down payment, RallyNest court booking '.$booking->reference.' · '
                .$booking->booking_date->format('D j M').' · '
                .$group->map(fn (Booking $one) => ($one->court?->name ?? 'Court').' '
                    .hour_label($one->start_hour).' to '.hour_label($one->endsAtHour()))->implode(', '),
            // Matches the 30-minute hold below.
            'invoice_duration' => 1800,
            'success_redirect_url' => route('booking.pay', $booking->reference),
            'failure_redirect_url' => route('booking.pay', $booking->reference),
        ];

        if ($booking->customer_email) {
            $body['customer'] = ['email' => $booking->customer_email];
        }

        return $this->send($body);
    }

    /**
     * One invoice for an open play player's down payment.
     *
     * @return array{id: string, url: string}
     */
    public function createOpenPlayInvoice(OpenPlayPlayer $player): array
    {
        $session = $player->session;
        $body = [
            'external_id' => $player->reference.'-'.Str::lower(Str::random(6)),
            'amount' => Booking::downPaymentFor($player->amount),
            'currency' => 'PHP',
            'description' => '50% non-refundable down payment, RallyNest open play '.$player->reference.' · '
                .$session->session_date->format('D j M').' '.hour_label($session->start_hour),
            'invoice_duration' => 1800,
            'success_redirect_url' => route('open-play.join.pay', $player->reference),
            'failure_redirect_url' => route('open-play.join.pay', $player->reference),
        ];

        if ($player->email) {
            $body['customer'] = ['email' => $player->email];
        }

        return $this->send($body);
    }

    /** @return array{id: string, url: string} */
    private function send(array $body): array
    {
        // Empty means every channel switched on in the Xendit dashboard.
        if ($methods = config('services.xendit.methods')) {
            $body['payment_methods'] = $methods;
        }

        $response = Http::withBasicAuth((string) config('services.xendit.secret_key'), '')
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.xendit.co/v2/invoices', $body);

        $id = $response->json('id');
        $url = $response->json('invoice_url');

        if (! $response->successful() || ! $id || ! $url) {
            throw new RuntimeException('Xendit invoice failed: HTTP '.$response->status().' '.$response->body());
        }

        return ['id' => $id, 'url' => $url];
    }

    /**
     * Xendit sends the dashboard's webhook verification token in x-callback-token.
     */
    public function validToken(?string $token): bool
    {
        $expected = (string) config('services.xendit.callback_token');

        return $expected !== '' && $token !== null && hash_equals($expected, $token);
    }
}
