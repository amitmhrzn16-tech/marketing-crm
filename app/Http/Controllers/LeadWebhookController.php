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
     * POST /api/webhooks/leads/website — "Book a Pickup" form on the packrs site.
     *
     * The site posts one booking per request (MarketingLeadDispatcher), signed
     * with HMAC-SHA256 over the raw body using the shared secret both sides hold
     * (MARKETING_LEADS_WEBHOOK_SECRET there, PACKRS_WEBSITE_LEAD_SECRET here).
     *
     * The pickup form carries fields no ad platform does — address, business
     * type, average volume — so after ingest() has deduped/created the lead we
     * fold those into notes + location_label, keyed by booking id so a re-send
     * never appends the same block twice.
     */
    public function website(Request $request, ScraperService $scraper): JsonResponse
    {
        $this->verifyWebsiteSignature($request);

        $data = $request->validate([
            'id'                  => 'required|integer',
            'name'                => 'required|string|max:160',
            'phone'               => 'required|string|max:40',
            'email'               => 'nullable|email|max:160',
            'address'             => 'nullable|string|max:500',
            'business_registered' => 'nullable|boolean',
            'business_type'       => 'nullable|string|max:120',
            'avg_volume'          => 'nullable|string|max:120',
            'notes'               => 'nullable|string|max:5000',
            'submitted_at'        => 'nullable|string|max:40',
        ]);

        $handle = 'packrs_booking:' . $data['id'];

        $records = [[
            'name'           => $data['name'],
            'email'          => $data['email'] ?? null,
            'phone'          => $data['phone'],
            'source_handle'  => $handle,
            'location_label' => $data['address'] ?? null,
            'raw'            => $request->all(),
        ]];

        $result = $scraper->ingest('website', 'packrs_pickup_form', $records);

        $this->attachPickupDetails($data, $handle);

        $this->notifyWebhook('Website · Book a Pickup', 'website', (string) $data['id'], $result);

        Log::info('webhook.website.ingested', ['booking_id' => $data['id']] + $result);

        return response()->json(['ok' => true, ...$result]);
    }

    /**
     * Fold the pickup-only fields onto the lead ingest() just wrote.
     *
     * ingest() dedupes on email > phone > source+handle and, on a duplicate,
     * only back-fills the columns it knows about — so without this the address
     * and business details of a repeat customer would be silently dropped.
     */
    private function attachPickupDetails(array $data, string $handle): void
    {
        $lead = $this->resolveLead($data, $handle);
        if (!$lead) {
            return;
        }

        $marker = "Pickup request #{$data['id']}";
        if (str_contains((string) $lead->notes, $marker)) {
            return; // Already recorded — the site re-sent an earlier booking.
        }

        $submittedAt = $data['submitted_at'] ?? '';
        $lines = [$submittedAt !== '' ? "{$marker} · {$submittedAt}" : $marker];

        foreach ([
            'Address'             => $data['address'] ?? null,
            'Business registered' => array_key_exists('business_registered', $data) && $data['business_registered'] !== null
                ? ($data['business_registered'] ? 'Yes' : 'No')
                : null,
            'Business type'       => $data['business_type'] ?? null,
            'Avg volume'          => $data['avg_volume'] ?? null,
            'Customer notes'      => $data['notes'] ?? null,
        ] as $label => $value) {
            if ($value !== null && $value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        }

        $block = implode("\n", $lines);

        $lead->notes = $lead->notes ? $lead->notes . "\n\n" . $block : $block;
        $lead->location_label = $lead->location_label ?: ($data['address'] ?? null);
        $lead->save();
    }

    /** Mirror of ingest()'s dedupe precedence so we land on the same row it did. */
    private function resolveLead(array $data, string $handle): ?Lead
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;

        $digits = preg_replace('/\D+/', '', (string) $data['phone']) ?? '';
        $phone  = strlen($digits) >= 7 ? $digits : null;

        return match (true) {
            (bool) $email => Lead::where('email', $email)->first(),
            (bool) $phone => Lead::where('phone', $phone)->first(),
            default       => Lead::where('source', 'website')->where('source_handle', $handle)->first(),
        };
    }

    private function verifyWebsiteSignature(Request $request): void
    {
        $secret = (string) config('services.packrs.website_lead_secret');
        if ($secret === '') {
            Log::warning('webhook.website.secret_not_configured');
            abort(401, 'Website lead webhook not configured');
        }

        $sig      = (string) $request->header('X-Packrs-Signature', '');
        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);
        if (!hash_equals($expected, $sig)) {
            abort(401, 'Invalid Packrs signature');
        }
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
