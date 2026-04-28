<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin WhatsApp Cloud API (Meta Business) client.
 *
 * Env required:
 *   WHATSAPP_PHONE_NUMBER_ID
 *   WHATSAPP_ACCESS_TOKEN
 *   WHATSAPP_API_VERSION (default: v19.0)
 *   WHATSAPP_DEFAULT_LOCALE (default: en_US)
 */
final class WhatsAppService
{
    private string $phoneNumberId;
    private string $accessToken;
    private string $apiVersion;
    private string $defaultLocale;

    public function __construct()
    {
        $this->phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        $this->accessToken   = (string) config('services.whatsapp.access_token');
        $this->apiVersion    = (string) config('services.whatsapp.api_version', 'v19.0');
        $this->defaultLocale = (string) config('services.whatsapp.default_locale', 'en_US');
    }

    private function ensureConfigured(): void
    {
        if ($this->phoneNumberId === '' || $this->accessToken === '') {
            throw new RuntimeException('WhatsApp credentials are not configured.');
        }
    }

    /**
     * Send a pre-approved template message.
     *
     * @param  string              $to           E.164 phone (e.g. 977981XXXXXXX)
     * @param  string              $templateName Approved template name (e.g. "welcome_lead")
     * @param  array<int,string>   $bodyParams   Values for {{1}}, {{2}}, ... in order
     * @param  string|null         $locale       e.g. en_US; falls back to default
     */
    public function sendTemplate(
        string $to,
        string $templateName,
        array $bodyParams = [],
        ?string $locale = null,
    ): array {
        $this->ensureConfigured();
        $components = [];
        if (!empty($bodyParams)) {
            $components[] = [
                'type'       => 'body',
                'parameters' => array_map(
                    static fn (string $v) => ['type' => 'text', 'text' => $v],
                    $bodyParams,
                ),
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to'                => $this->normalize($to),
            'type'              => 'template',
            'template'          => [
                'name'       => $templateName,
                'language'   => ['code' => $locale ?? $this->defaultLocale],
                'components' => $components,
            ],
        ];

        return $this->post($payload);
    }

    /**
     * Send a plain-text message (only valid inside the 24-hour customer-service window).
     */
    public function sendText(string $to, string $message): array
    {
        $this->ensureConfigured();
        return $this->post([
            'messaging_product' => 'whatsapp',
            'to'                => $this->normalize($to),
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => $message],
        ]);
    }

    private function post(array $payload): array
    {
        $url = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/messages";

        try {
            $response = Http::withToken($this->accessToken)
                ->acceptJson()
                ->timeout(15)
                ->retry(2, 250, throw: false)
                ->post($url, $payload)
                ->throw();

            return $this->unwrap($response);
        } catch (RequestException $e) {
            Log::error('whatsapp.send_failed', [
                'payload' => $payload,
                'status'  => $e->response?->status(),
                'body'    => $e->response?->body(),
            ]);
            throw $e;
        }
    }

    private function unwrap(Response $response): array
    {
        $data = $response->json();
        return is_array($data) ? $data : ['raw' => (string) $response->body()];
    }

    private function normalize(string $phone): string
    {
        // Strip anything that isn't a digit. WhatsApp expects no leading +.
        return preg_replace('/\D+/', '', $phone) ?? $phone;
    }
}
