<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class BrevoService
{
    private string $apiKey;
    private string $fromEmail;
    private string $fromName;
    private ?string $smsSender;

    public function __construct()
    {
        $this->apiKey    = (string) config('services.brevo.api_key');
        $this->fromEmail = (string) config('services.brevo.from_email');
        $this->fromName  = (string) config('services.brevo.from_name', 'CRM');
        $this->smsSender = config('services.brevo.sms_sender');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    private function ensureConfigured(): void
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('Brevo API key is not configured. Set BREVO_API_KEY in .env');
        }
    }

    public function sendTransactionalEmail(
        string $toEmail,
        string $subject,
        string $htmlBody,
        ?string $toName = null,
        array $params = [],
    ): array {
        $this->ensureConfigured();

        $payload = [
            'sender'      => ['email' => $this->fromEmail, 'name' => $this->fromName],
            'to'          => [['email' => $toEmail, 'name' => $toName ?? $toEmail]],
            'subject'     => $subject,
            'htmlContent' => $htmlBody,
        ];
        if (!empty($params)) {
            $payload['params'] = (object) $params;
        }

        return $this->request('POST', 'https://api.brevo.com/v3/smtp/email', $payload);
    }

    public function sendSms(string $to, string $message): array
    {
        $this->ensureConfigured();
        return $this->request('POST', 'https://api.brevo.com/v3/transactionalSMS/sms', [
            'sender'    => $this->smsSender ?? 'CRM',
            'recipient' => preg_replace('/\D+/', '', $to),
            'content'   => $message,
            'type'      => 'transactional',
        ]);
    }

    private function request(string $method, string $url, array $json): array
    {
        try {
            $response = Http::withHeaders([
                    'api-key'      => $this->apiKey,
                    'accept'       => 'application/json',
                    'content-type' => 'application/json',
                ])
                ->timeout(15)
                ->retry(2, 250, throw: false)
                ->send($method, $url, ['json' => $json])
                ->throw();

            return $response->json() ?? [];
        } catch (RequestException $e) {
            Log::error('brevo.request_failed', [
                'url'    => $url,
                'status' => $e->response?->status(),
                'body'   => $e->response?->body(),
            ]);
            throw $e;
        }
    }
}
