<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ScrapeJob;
use App\Services\ApifyService;
use App\Services\ScraperService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ScrapeLeadsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 360;
    public int $backoff = 30;

    public function __construct(
        public string $source,
        public string $keyword,
        public string $jobId,
        public ?int $requestedBy = null,
        public ?string $location = null,
    ) {
    }

    public function handle(ScraperService $scraper, ApifyService $apify): void
    {
        $tracker = ScrapeJob::where('job_id', $this->jobId)->first();
        $tracker?->forceFill([
            'status'     => ScrapeJob::STATUS_RUNNING,
            'started_at' => now(),
        ])->save();

        try {
            $provider = (string) config('services.scraper.provider', 'openclaw');

            $records = match ($provider) {
                'apify'    => $apify->runActor($this->source, $this->keyword, 100, $this->location),
                'openclaw' => $this->fetchFromOpenclaw(),
                default    => throw new RuntimeException("Unknown scraper provider: {$provider}"),
            };

            $result = $scraper->ingest($this->source, $this->keyword, $records, $this->location);

            $tracker?->forceFill([
                'status'          => ScrapeJob::STATUS_DONE,
                'finished_at'     => now(),
                'created_leads'   => $result['created'],
                'duplicate_leads' => $result['duplicates'],
                'skipped_leads'   => $result['skipped'],
            ])->save();

            Log::info('scraper.ingested', [
                'jobId'    => $this->jobId,
                'provider' => $provider,
                'source'   => $this->source,
                'location' => $this->location,
                ...$result,
            ]);
        } catch (\Throwable $e) {
            $tracker?->forceFill([
                'status'      => ScrapeJob::STATUS_FAILED,
                'finished_at' => now(),
                'error'       => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
            throw $e;
        }
    }

    /**
     * Legacy OpenClaw fetch — kept so existing deployments keep working
     * when SCRAPER_PROVIDER=openclaw (the default).
     */
    private function fetchFromOpenclaw(): array
    {
        $base = (string) config('services.openclaw.base_url');
        $key  = (string) config('services.openclaw.api_key');

        if ($base === '') {
            Log::warning('openclaw.not_configured', ['jobId' => $this->jobId]);
            return [];
        }

        return Http::withToken($key)
            ->acceptJson()
            ->timeout(60)
            ->post(rtrim($base, '/') . '/scrape', [
                'source'  => $this->source,
                'keyword' => $this->keyword,
                'limit'   => 200,
            ])
            ->throw()
            ->json('records') ?? [];
    }
}
