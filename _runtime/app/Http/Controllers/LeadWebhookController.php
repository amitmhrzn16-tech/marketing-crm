<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\ScraperService;
use App\Services\SlackNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Inbound lead-form webhooks for ad platforms.
 *
 * Each endpoint normalizes its payload to the same shape
 * ScraperService::ingest() already accepts, so deduping/enrichment
 * stays in one place.
 *
 * Routes are registered without auth:sanctum — providers can't carry a
 * bearer token. We authenticate via per-platform signature verification.
 */
class LeadWebhookController extends Controller
{
    /**
     * GET /api/webhooks/leads/meta — Meta verification handshake.
     * Meta sends this once when the webhook is first subscribed.
     */
    public function metaVerify(Request $request)
    {
        $expected = (string) config('services.meta_lead_ads.verify_token');
        if ($expected !== ''
            && $request->query('hub_mode') === 'subscribe'
            && $request->query('hub_verify_token') === $expected) {
            return response((string) $request->query('hub_challenge'), 200);
        }
        abort(403);
    }

    /**
     * POST /api/webhooks/leads/meta — Meta Lead Ads (Facebook + Instagram).
     *
     * The webhook payload only carries leadgen_id; the actual field_data
     * has to be pulled from the Graph API with a Page access token.
     */
    public function meta(Request $request, ScraperService $scraper): JsonResponse
    {
        $this->verifyMetaSignature($request);

        $records = [];
        $formId  = null;

        foreach ($request->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'leadgen') {
                    continue;
                }

                $value     = $change['value'] ?? [];
                $leadgenId = $value['leadgen_id'] ?? null;
                $formId  ??= $value['form_id'] ?? null;

                if (!$leadgenId) {
                    continue;
                }

                $lead = $this->fetchMetaLead((string) $leadgenId);
                if (!$lead) {
                    continue;
                }

                $fields = collect($lead['field_data'] ?? [])
                    ->mapWithKeys(fn ($f) => [strtolower((string) ($f['name'] ?? '')) => $f['values'][0] ?? null])
                    ->all();

                $name = $fields['full_name']
                    ?? trim(($fields['first_name'] ?? '') . ' ' . ($fields['last_name'] ?? ''));

                $records[] = [
                    'name'          => $name !== '' ? $name : null,
                    'email'         => $fields['email'] ?? null,
                    'phone'         => $fields['phone_number'] ?? ($fields['phone'] ?? null),
                    'source_handle' => 'leadgen:' . $leadgenId,
                    'raw'           => $lead,
                ];
            }
        }

        $keyword = 'meta_lead_ads:' . ($formId ?? 'unknown');
        $result  = $scraper->ingest('meta_lead_ads', $keyword, $records);

        $this->notifyWebhook('Meta Lead Ads', 'meta_lead_ads', $formId, $result);

        Log::info('webhook.meta.ingested', $result);
        return response()->json(['ok' => true, ...$result]);
    }

    /**
     * POST /api/webhooks/leads/tiktok — TikTok Lead Generation.
     */
    public function tiktok(Request $request, ScraperService $scraper): JsonResponse
    {
        $this->verifyTiktokSignature($request);

        $records = [];
        $rows    = $request->input('data', []);
        if (!is_array($rows) || array_is_list($rows) === false) {
            $rows = [$rows];
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $records[] = [
                'name'          => $row['name'] ?? ($row['full_name'] ?? null),
                'email'         => $row['email'] ?? null,
                'phone'         => $row['phone_number'] ?? ($row['phone'] ?? null),
                'source_handle' => 'tiktok_lead:' . ($row['lead_id'] ?? ''),
                'raw'           => $row,
            ];
        }

        $keyword = 'tiktok_lead_ads:' . ($request->input('form_id', 'unknown'));
        $result  = $scraper->ingest('tiktok_lead_ads', $keyword, $records);

        $this->notifyWebhook('TikTok Lead Generation', 'tiktok_lead_ads', $request->input('form_id'), $result);

        Log::info('webhook.tiktok.ingested', $result);
        return response()->json(['ok' => true, ...$result]);
    }

    /**
     * POST /api/webhooks/leads/google — Google Ads Lead Form Extension.
     *
     * Google posts user_column_data as an array of {column_name, string_value}.
     * Authenticated via the shared `google_key` you set on the lead form.
     */
    public function google(Request $request, ScraperService $scraper): JsonResponse
    {
        $expected = (string) config('services.google_lead_ads.key');
        if ($expected === '' || $request->input('google_key') !== $expected) {
            abort(401, 'Invalid Google lead form key');
        }

        $userColumn = collect($request->input('user_column_data', []))
            ->mapWithKeys(fn ($c) => [strtolower((string) ($c['column_name'] ?? '')) => $c['string_value'] ?? null])
            ->all();

        $name = $userColumn['full name']
            ?? trim(($userColumn['first name'] ?? '') . ' ' . ($userColumn['last name'] ?? ''));

        $records = [[
            'name'          => $name !== '' ? $name : null,
            'email'         => $userColumn['email'] ?? ($userColumn['user email'] ?? null),
            'phone'         => $userColumn['phone number'] ?? ($userColumn['phone'] ?? null),
            'source_handle' => 'google_lead:' . ($request->input('lead_id') ?? ''),
            'raw'           => $request->all(),
        ]];

        $keyword = 'google_lead_form:' . ($request->input('campaign_id') ?? 'unknown');
        $result  = $scraper->ingest('google_lead_ads', $keyword, $records);

        $this->notifyWebhook('Google Ads Lead Form', 'google_lead_ads', $request->input('campaign_id'), $result);

        Log::info('webhook.google.ingested', $result);
        return response()->json(['ok' => true, ...$result]);
    }

    /**
     * Send a single summary Slack notification per webhook batch — per-lead
     * pings would flood the channel during ad campaigns.
     */
    private function notifyWebhook(string $platform, string $source, ?string $formOrCampaignId, array $result): void
    {
        $created = (int) ($result['created'] ?? 0);
        if ($created === 0) return;

        app(SlackNotifier::class)->dispatchEvent(
            'lead.webhook_received',
            "{$platform} · {$created} new lead" . ($created === 1 ? '' : 's'),
            '',
            [
                ['label' => 'Source',     'value' => $source],
                ['label' => 'Form / Campaign ID', 'value' => $formOrCampaignId ?: 'unknown'],
                ['label' => 'New leads',  'value' => $created],
                ['label' => 'Duplicates', 'value' => (int) ($result['duplicates'] ?? 0)],
                ['label' => 'Skipped',    'value' => (int) ($result['skipped'] ?? 0)],
            ]
        );
    }

    private function fetchMetaLead(string $leadgenId): ?array
    {
        $token   = (string) config('services.meta_lead_ads.access_token');
        $version = (string) config('services.meta_lead_ads.api_version', 'v19.0');
        if ($token === '') {
            Log::warning('meta_lead_ads.not_configured');
            return null;
        }

        try {
            return Http::withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->get("https://graph.facebook.com/{$version}/{$leadgenId}", [
                    'fields' => 'id,created_time,form_id,field_data,platform',
                ])
                ->throw()
                ->json();
        } catch (\Throwable $e) {
            Log::error('meta_lead_ads.fetch_failed', [
                'leadgen_id' => $leadgenId,
                'error'      => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function verifyMetaSignature(Request $request): void
    {
        $secret = (string) config('services.meta_lead_ads.app_secret');
        if ($secret === '') {
            return; // Skip in dev when not configured
        }

        $sig      = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);
        if (!hash_equals($expected, $sig)) {
            abort(401, 'Invalid Meta signature');
        }
    }

    private function verifyTiktokSignature(Request $request): void
    {
        $secret = (string) config('services.tiktok_lead_ads.app_secret');
        if ($secret === '') {
            return;
        }

        $sig      = (string) $request->header('X-Tts-Signature', '');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        if (!hash_equals($expected, $sig)) {
            abort(401, 'Invalid TikTok signature');
        }
    }
}
