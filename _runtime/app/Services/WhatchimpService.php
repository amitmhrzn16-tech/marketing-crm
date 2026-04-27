<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Whatchimp WhatsApp provider.
 *   Send:               POST   {base}/whatsapp/send
 *   Get conversation:   GET    {base}/whatsapp/get/conversation
 *   Message status:     GET    {base}/whatsapp/get/message-status
 *   Trigger bot:        POST   {base}/whatsapp/trigger-bot
 *
 * Auth is passed as Bearer + x-api-key — Whatchimp's docs should say which one.
 * All paths configurable via services.whatchimp.* / WHATCHIMP_*_PATH env vars.
 */
final class WhatchimpService
{
    private string $apiKey;
    private string $baseUrl;
    private string $sendPath;
    private string $templateSendPath;
    private string $conversationPath;
    private string $statusPath;
    private string $triggerBotPath;
    private string $fromNumber;
    private string $phoneNumberId;
    private int    $defaultLimit;

    public function __construct()
    {
        $this->apiKey           = (string) config('services.whatchimp.api_key');
        $this->baseUrl          = rtrim((string) config('services.whatchimp.base_url', 'https://app.whatchimp.com/api/v1'), '/');
        $this->sendPath         = $this->normalizePath(config('services.whatchimp.send_path',          'whatsapp/send'));
        $this->templateSendPath = $this->normalizePath(config('services.whatchimp.template_send_path', 'whatsapp/send/template'));
        $this->conversationPath = $this->normalizePath(config('services.whatchimp.conversation_path',  'whatsapp/get/conversation'));
        $this->statusPath       = $this->normalizePath(config('services.whatchimp.status_path',        'whatsapp/get/message-status'));
        $this->triggerBotPath   = $this->normalizePath(config('services.whatchimp.trigger_bot_path',   'whatsapp/trigger-bot'));
        $this->fromNumber       = (string) config('services.whatchimp.from', '');
        $this->phoneNumberId    = (string) config('services.whatchimp.phone_number_id', '');
        $this->defaultLimit     = (int)    config('services.whatchimp.default_limit', 50);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    private function ensureConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Whatchimp API key is not configured. Set WHATCHIMP_API_KEY in .env');
        }
    }

    /* -------------------------------------------- Send -- */

    public function sendText(string $to, string $message): array
    {
        return $this->post($this->sendPath, array_filter([
            'phone_number_id' => $this->phoneNumberId ?: null,
            'from'            => $this->fromNumber ?: null,
            'phone_number'    => $this->normalize($to),
            'phone'           => $this->normalize($to),
            'message'         => $message,
            'type'            => 'text',
        ]));
    }

    /**
     * Send an approved template message. The $template argument can be either
     * the numeric Whatchimp template_id (preferred) or a template name string.
     */
    public function sendTemplate(string $to, string $template, array $bodyParams = [], ?string $locale = null): array
    {
        $payload = [
            'phone_number_id' => $this->phoneNumberId ?: null,
            'phone_number'    => $this->normalize($to),
            'language'        => $locale,
            'locale'          => $locale,
            'params'          => array_values($bodyParams),
        ];

        if (ctype_digit($template)) {
            $payload['template_id'] = (int) $template;
        } else {
            $payload['template_name'] = $template;
        }

        return $this->post($this->templateSendPath, array_filter($payload, fn ($v) => $v !== null));
    }

    /* --------------------------------------------- Read -- */

    /**
     * Fetch the conversation history for a given number. Returns raw provider payload.
     * Caller is responsible for mapping into our `messages` table.
     */
    public function fetchConversation(string $phone, ?int $limit = null): array
    {
        return $this->get($this->conversationPath, array_filter([
            'phone_number_id' => $this->phoneNumberId ?: null,
            'phone_number'    => $this->normalize($phone),
            'limit'           => $limit ?? $this->defaultLimit,
        ]));
    }

    public function messageStatus(string $messageId): array
    {
        return $this->get($this->statusPath, array_filter([
            'phone_number_id' => $this->phoneNumberId ?: null,
            'message_id'      => $messageId,
        ]));
    }

    public function triggerBot(string $phone, string $botFlowId): array
    {
        return $this->post($this->triggerBotPath, array_filter([
            'phone_number_id'     => $this->phoneNumberId ?: null,
            'phone_number'        => $this->normalize($phone),
            'bot_flow_unique_id'  => $botFlowId,
        ]));
    }

    /**
     * Whatchimp uses a top-level {status, message} envelope where status="1"
     * means success. This helper lets callers distinguish 200-OK-but-rejected
     * from actual success.
     */
    public static function isSuccessEnvelope(array $body): bool
    {
        return (string) ($body['status'] ?? '') === '1';
    }

    /* ------------------------------------------- HTTP -- */

    private function post(string $path, array $payload): array
    {
        $this->ensureConfigured();

        try {
            $response = Http::withToken($this->apiKey)
                ->withHeaders(['x-api-key' => $this->apiKey, 'Accept' => 'application/json'])
                ->asJson()
                ->timeout(15)
                ->post($this->baseUrl . $path, $payload)
                ->throw();

            return ['ok' => true, 'status' => $response->status(), 'body' => $response->json() ?? $response->body()];
        } catch (RequestException $e) {
            Log::warning('whatchimp.post_failed', [
                'path'   => $path,
                'status' => $e->response?->status(),
                'body'   => $e->response?->body(),
            ]);
            throw new RuntimeException(
                'Whatchimp ' . $path . ' failed: ' . ($e->response?->body() ?? $e->getMessage())
            );
        }
    }

    private function get(string $path, array $query): array
    {
        $this->ensureConfigured();

        try {
            $response = Http::withToken($this->apiKey)
                ->withHeaders(['x-api-key' => $this->apiKey, 'Accept' => 'application/json'])
                ->timeout(15)
                ->get($this->baseUrl . $path, $query)
                ->throw();

            $body = $response->json();
            return is_array($body) ? $body : ['raw' => $response->body()];
        } catch (RequestException $e) {
            Log::warning('whatchimp.get_failed', [
                'path'   => $path,
                'status' => $e->response?->status(),
                'body'   => $e->response?->body(),
            ]);
            throw new RuntimeException(
                'Whatchimp ' . $path . ' failed: ' . ($e->response?->body() ?? $e->getMessage())
            );
        }
    }

    private function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) return substr($digits, 2);
        return $digits;
    }

    private function normalizePath(mixed $path): string
    {
        return '/' . ltrim((string) $path, '/');
    }
}
