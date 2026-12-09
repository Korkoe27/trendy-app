<?php

namespace App\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Arkesel SMS API v2 (POST /api/v2/sms/send). Ported from mykonos-app. */
class ArkeselSmsSender implements SmsSender
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $sender,
        private readonly string $baseUrl = 'https://sms.arkesel.com',
    ) {}

    public function send(string $to, string $message): ?string
    {
        if (! $this->apiKey) {
            throw new RuntimeException('Arkesel is not configured: set ARKESEL_API_KEY.');
        }

        $response = Http::timeout(15)->acceptJson()->asJson()
            ->withHeaders(['api-key' => $this->apiKey])
            ->post(rtrim($this->baseUrl, '/').'/api/v2/sms/send', [
                'sender' => $this->sender,
                'message' => $message,
                'recipients' => [$to],
            ]);

        $json = $response->json() ?? [];

        // The body is not logged: it contains the customer's number and the order details.
        if (! $response->successful() || ($json['status'] ?? null) !== 'success') {
            throw new RuntimeException('Arkesel refused the SMS: '.($json['message'] ?? 'HTTP '.$response->status()));
        }

        return isset($json['data'][0]['id']) ? (string) $json['data'][0]['id'] : null;
    }
}
