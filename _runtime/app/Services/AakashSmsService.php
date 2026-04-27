<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * aakashsms.com — Nepal SMS gateway.
 *
 * Docs assume the v3 send endpoint:
 *   POST https://sms.aakashsms.com/sms/v3/send
 *   body: { auth_token, to, text }
 *
 * Override via env if the endpoint differs:
 *   AAKASHSMS_BASE_URL, AAKASHSMS_SEND_PATH
 */
final class AakashSmsService
{
    private string $authToken;
    private string $baseUrl;
    private string $sendPath;

    public function __construct()
    {
        $this->authToken = (string) config('services.aakashsms.auth_token');
        $this->baseUrl   = rtrim((string) config('services.aakashsms.base_url', 'https://sms.aakashsms.com'), '/');
        $this->sendPath  = '/' . ltrim((string) config('services.aakashsms.send_path', 'sms/v3/send'), '/');
    }

    public function isConfigured(): bool
    {
        return $this->authToken !== '';
    }

    private function ensureConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('aakashsms auth token is not configured. Set AAKASHSMS_AUTH_TOKEN in .env');
        }
    }

    /**
     * Send an SMS to a Nepali number. The provider expects a 10-digit number without country code
     * (e.g. 98XXXXXXXX); we strip non-digits and any leading 977.
     */
    public function send(string $to, string $message): array
    {
        $this->ensureConfigured();

        $normalized = preg_replace('/\D+/', '', $to) ?? '';
        if (str_starts_with($normalized, '977')) {
            $normalized = substr($normalized, 3);
        }

        $payload = [
            'auth_token' => $this->authToken,
            'to'         => $normalized,
            'text'       => $message,
        ];

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(15)
                ->post($this->baseUrl . $this->sendPath, $payload);

            $body = $response->json();

            // aakashsms returns HTTP 200 even on auth failures; the actual
            // outcome lives in body.error / body.message.
            if (is_array($body) && array_key_exists('error', $body) && $body['error']) {
                throw new RuntimeException(
                    'aakashsms: ' . ($body['message'] ?? 'provider returned error=true')
                );
            }
            if ($response->failed()) {
                throw new RuntimeException(
                    'aakashsms HTTP ' . $response->status() . ': ' . $response->body()
                );
            }

            return ['ok' => true, 'status' => $response->status(), 'body' => $body ?? $response->body()];
        } catch (RequestException $e) {
            Log::warning('aakashsms.send_failed', [
                'status' => $e->response?->status(),
                'body'   => $e->response?->body(),
                'to'     => $normalized,
            ]);
            throw new RuntimeException(
                'aakashsms request failed: ' . ($e->response?->body() ?? $e->getMessage())
            );
        }
    }
}
