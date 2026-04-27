<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ScrapeJob;
use App\Services\ScraperService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScrapeLeadsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $timeout = 600;
    public int $backoff = 30;

    public function __construct(
        public string $source,
        public string $keyword,
        public string $jobId,
        public ?int $requestedBy = null,
    ) {
    }

    public function handle(ScraperService $scraper): void
    {
        $tracker = ScrapeJob::find($this->jobId);
        $tracker?->update(['status' => 'running', 'started_at' => now(), 'error' => null]);

        $token = (string) config('services.apify.token');
        if ($token === '') {
            $msg = 'APIFY_TOKEN not configured — set it in backend/.env';
            $tracker?->update(['status' => 'failed', 'finished_at' => now(), 'error' => $msg]);
            return;
        }

        $req = $this->buildRequest($this->source, $this->keyword);
        if (!$req) {
            $tracker?->update(['status' => 'failed', 'finished_at' => now(), 'error' => "Unsupported source: {$this->source}"]);
            return;
        }

        $runTimeout = (int) config('services.apify.run_timeout', 240);
        $actorPath  = str_replace('/', '~', $req['actor']);
        $url        = "https://api.apify.com/v2/acts/{$actorPath}/run-sync-get-dataset-items"
                    . "?token={$token}&timeout={$runTimeout}";

        try {
            $response = Http::acceptJson()
                ->timeout($runTimeout + 30)
                ->post($url, $req['input'])
                ->throw();

            $items = $response->json() ?? [];
            if (!is_array($items)) {
                $items = [];
            }

            $records = [];
            foreach ($items as $item) {
                if (!is_array($item)) continue;
                $rec = $this->mapRecord($this->source, $item);
                if ($rec) $records[] = $rec;
            }

            $result = $scraper->ingest($this->source, $this->keyword, $records);

            Log::info('apify.ingested', [
                'jobId'  => $this->jobId,
                'source' => $this->source,
                'fetched' => count($items),
                ...$result,
            ]);

            $tracker?->update([
                'status'          => 'done',
                'finished_at'     => now(),
                'records_fetched' => count($items),
                'created_leads'   => $result['created'],
                'duplicate_leads' => $result['duplicates'],
                'skipped_leads'   => $result['skipped'],
            ]);
        } catch (Throwable $e) {
            $tracker?->update([
                'status'      => 'failed',
                'finished_at' => now(),
                'error'       => mb_substr($e->getMessage(), 0, 500),
            ]);
            throw $e;
        }
    }

    private function buildRequest(string $source, string $keyword): ?array
    {
        $limit = (int) config('services.apify.results_limit', 50);

        return match ($source) {
            'maps' => [
                'actor' => (string) config('services.apify.actor_maps'),
                'input' => [
                    'searchStringsArray'        => [$keyword],
                    'maxCrawledPlacesPerSearch' => $limit,
                    'language'                  => 'en',
                    'scrapeContacts'            => true,
                ],
            ],
            'instagram' => [
                'actor' => (string) config('services.apify.actor_instagram'),
                'input' => [
                    'search'        => ltrim($keyword, '#'),
                    'searchType'    => 'hashtag',
                    'resultsType'   => 'posts',
                    'resultsLimit'  => $limit,
                ],
            ],
            'tiktok' => [
                'actor' => (string) config('services.apify.actor_tiktok'),
                'input' => [
                    'searchQueries'   => [$keyword],
                    'resultsPerPage'  => $limit,
                    'shouldDownloadVideos' => false,
                    'shouldDownloadCovers' => false,
                ],
            ],
            'facebook' => [
                'actor' => (string) config('services.apify.actor_facebook'),
                'input' => [
                    'startUrls' => [['url' => $keyword]],
                    'resultsLimit' => $limit,
                ],
            ],
            default => null,
        };
    }

    private function mapRecord(string $source, array $item): ?array
    {
        $extractEmail = function (string $text): ?string {
            return preg_match('/[\w.+-]+@[\w-]+\.[\w.-]+/', $text, $m) ? $m[0] : null;
        };
        $extractPhone = function (string $text): ?string {
            if (preg_match('/(\+?\d[\d\s().\-]{6,}\d)/', $text, $m)) {
                $digits = preg_replace('/\D+/', '', $m[1]) ?? '';
                return strlen($digits) >= 7 ? $m[1] : null;
            }
            return null;
        };

        switch ($source) {
            case 'maps':
                $emails = $item['emails'] ?? [];
                $phones = $item['phones'] ?? [];
                return [
                    'name'          => $item['title'] ?? null,
                    'email'         => is_array($emails) ? ($emails[0] ?? null) : null,
                    'phone'         => $item['phoneUnformatted']
                                       ?? $item['phone']
                                       ?? (is_array($phones) ? ($phones[0] ?? null) : null),
                    'source_handle' => $item['placeId'] ?? $item['url'] ?? null,
                    'raw'           => $item,
                ];

            case 'instagram':
                $blob = trim(($item['caption'] ?? '') . ' ' . ($item['ownerFullName'] ?? ''));
                return [
                    'name'          => $item['ownerFullName'] ?? $item['ownerUsername'] ?? null,
                    'email'         => $extractEmail($blob),
                    'phone'         => $extractPhone($blob),
                    'source_handle' => $item['ownerUsername'] ?? null,
                    'raw'           => $item,
                ];

            case 'tiktok':
                $author = $item['authorMeta'] ?? [];
                $blob   = (string) ($author['signature'] ?? '');
                return [
                    'name'          => $author['nickName'] ?? $author['name'] ?? null,
                    'email'         => $extractEmail($blob),
                    'phone'         => $extractPhone($blob),
                    'source_handle' => $author['name'] ?? null,
                    'raw'           => $item,
                ];

            case 'facebook':
                return [
                    'name'          => $item['title'] ?? $item['name'] ?? $item['pageName'] ?? null,
                    'email'         => $item['email'] ?? null,
                    'phone'         => $item['phone'] ?? null,
                    'source_handle' => $item['pageUrl'] ?? $item['url'] ?? null,
                    'raw'           => $item,
                ];
        }

        return null;
    }
}
