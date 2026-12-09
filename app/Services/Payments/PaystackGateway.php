<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Paystack hosted checkout for online orders. Ported from mykonos-app's PaystackGateway.
 *
 * Amounts are in pesewas (1 GHS = 100). A payment only counts as paid after verify() says so: the
 * webhook and the customer's return page both verify with Paystack before the order is confirmed.
 */
class PaystackGateway
{
    public function __construct(
        private readonly ?string $secretKey,
        private readonly ?string $webhookSecret = null,
        private readonly string $baseUrl = 'https://api.paystack.co',
        private readonly int $timeout = 20,
    ) {}

    public function isConfigured(): bool
    {
        return (bool) $this->secretKey;
    }

    /**
     * Start a hosted checkout. Returns the Paystack page the customer must visit to pay.
     *
     * @param  array<string, mixed>  $metadata
     *
     * @throws PaystackException
     */
    public function initialize(string $reference, string $email, int $amountPesewas, string $currency, string $callbackUrl, array $metadata = []): string
    {
        $response = $this->send(fn () => $this->client()->post($this->url('/transaction/initialize'), [
            'email' => $email,
            'amount' => $amountPesewas,
            'currency' => $currency,
            'reference' => $reference,
            'callback_url' => $callbackUrl,
            'metadata' => $metadata,
        ]));

        $json = $response->json() ?? [];

        if (! $response->successful() || ($json['status'] ?? false) !== true || empty($json['data']['authorization_url'])) {
            throw new PaystackException('Paystack rejected the payment request: '.($json['message'] ?? 'HTTP '.$response->status()));
        }

        return (string) $json['data']['authorization_url'];
    }

    /**
     * Ask Paystack what happened to a payment. The answer is the source of truth, not the webhook body.
     *
     * @return array{state: string, amount: ?int, currency: ?string, reason: string, raw: array<string, mixed>}
     *                                                                                                          state: success | failed | pending
     *
     * @throws PaystackException
     */
    public function verify(string $reference): array
    {
        $response = $this->send(fn () => $this->client()->get($this->url('/transaction/verify/'.rawurlencode($reference))));

        $json = $response->json() ?? [];
        $data = is_array($json['data'] ?? null) ? $json['data'] : [];
        $status = strtolower((string) ($data['status'] ?? ''));

        $state = match (true) {
            $response->successful() && $status === 'success' => 'success',
            in_array($status, ['failed', 'abandoned', 'reversed'], true) => 'failed',
            default => 'pending',
        };

        return [
            'state' => $state,
            'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
            'currency' => isset($data['currency']) ? (string) $data['currency'] : null,
            'reason' => (string) ($data['gateway_response'] ?? $json['message'] ?? ('HTTP '.$response->status())),
            'raw' => $json,
        ];
    }

    /**
     * Paystack signs webhooks. The timestamped header is checked with the webhook signing secret,
     * the legacy header with the API secret key.
     */
    public function verifyWebhookSignature(string $raw, ?string $signatureHeader, ?string $legacyHeader): bool
    {
        $modern = trim((string) $signatureHeader);
        $legacy = trim((string) $legacyHeader);

        return $modern !== ''
            ? $this->verifySigningSecret($raw, $modern)
            : $this->verifyLegacySignature($raw, $legacy);
    }

    /** `Paystack-Signature: t=<unix>,v1=<signature>`: HMAC-SHA512 over "{t}.{raw body}". Replays older than 5 minutes are refused. */
    private function verifySigningSecret(string $raw, string $header): bool
    {
        $secret = (string) $this->webhookSecret;

        if ($secret === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);

            if (count($pair) !== 2) {
                continue;
            }

            [$name, $value] = $pair;

            if ($name === 't') {
                $timestamp = ctype_digit($value) ? (int) $value : null;
            } elseif ($name === 'v1') {
                $signature = strtolower(trim(explode(':', $value, 2)[1] ?? $value));

                if ($signature !== '') {
                    $signatures[] = $signature;
                }
            }
        }

        if ($timestamp === null || $signatures === [] || abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha512', $timestamp.'.'.$raw, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /** Legacy `x-paystack-signature`: HMAC-SHA512 of the raw body with the API secret key. */
    private function verifyLegacySignature(string $raw, string $signature): bool
    {
        $secret = (string) $this->secretKey;

        if ($signature === '' || $secret === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $raw, $secret), strtolower($signature));
    }

    private function client(): PendingRequest
    {
        if (! $this->secretKey) {
            throw new PaystackException('Paystack is not configured: PAYSTACK_SECRET_KEY is not set.');
        }

        return Http::timeout($this->timeout)->acceptJson()->asJson()->withToken($this->secretKey);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').$path;
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException $e) {
            throw new PaystackException('Could not reach Paystack: '.$e->getMessage(), 0, $e);
        }
    }
}
