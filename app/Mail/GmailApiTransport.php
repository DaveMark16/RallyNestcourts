<?php

namespace App\Mail;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Sends mail through the Gmail API over HTTPS. Render's free plan blocks the
 * SMTP ports, so smtp.gmail.com cannot be reached from there.
 */
class GmailApiTransport extends AbstractTransport
{
    public function __construct(private array $config)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $raw = rtrim(strtr(base64_encode($message->toString()), '+/', '-_'), '=');

        $response = Http::withToken($this->accessToken())
            ->timeout(15)
            ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => $raw]);

        if (! $response->successful()) {
            throw new RuntimeException('Gmail send failed: HTTP '.$response->status().' '.$response->body());
        }
    }

    /** Google access tokens last an hour; keep one for 50 minutes. */
    private function accessToken(): string
    {
        return Cache::remember('gmail-api-token', 3000, function () {
            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $this->config['client_id'] ?? '',
                'client_secret' => $this->config['client_secret'] ?? '',
                'refresh_token' => $this->config['refresh_token'] ?? '',
                'grant_type' => 'refresh_token',
            ]);

            return $response->json('access_token')
                ?? throw new RuntimeException('Gmail token refresh failed: HTTP '.$response->status().' '.$response->body());
        });
    }

    public function __toString(): string
    {
        return 'gmail-api';
    }
}
