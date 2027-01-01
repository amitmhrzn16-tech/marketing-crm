<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeadSearch;
use App\Models\LeadSearchSetting;
use App\Models\ScrapeJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Searches for shops through Apify, never past the month's limit.
 *
 * Every start tells Apify the most it may charge and reserves that much here.
 * A start whose answer got lost counts in full and is not tried again, so
 * nothing is paid twice. What is found waits in Leads: nobody is messaged.
 */
class LeadSearches
{
    /** Apify's list prices per result on the free plan, December 2026, in dollars. The others are taken high on purpose. */
    private const PRICE = ['maps' => 0.004, 'instagram' => 0.0027];

    private const PRICE_OTHERS = 0.01;

    private const START = 0.01;

    /** A run that says nothing for so long is over. */
    private const GIVE_UP_HOURS = 3;

    public const MOST = 100;

    public function __construct(private readonly ApifyService $apify, private readonly ScraperService $scraper) {}

    /** The most one search may cost. Apify stops it there. */
    public static function most(string $source, int $count): float
    {
        return round(ceil((self::START + $count * (self::PRICE[$source] ?? self::PRICE_OTHERS)) * 1.25 * 100) / 100, 2);
    }

    /** This month, in Nepal. What isn't known yet counts as the most it may be. */
    public static function spent(): float
    {
        return round((float) ScrapeJob::query()->where('created_at', '>=', now('Asia/Kathmandu')->startOfMonth()->setTimezone(config('app.timezone')))
            ->selectRaw('coalesce(sum(coalesce(spent_usd, max_usd)), 0) as total')->value('total'), 4);
    }

    /** @throws RuntimeException with the sentence to show */
    public function start(string $source, string $keyword, ?string $location, int $count, ?int $by = null, ?LeadSearch $search = null, array $wants = []): ScrapeJob
    {
        $count = max(1, min(self::MOST, $count));

        return $this->paid(['source' => $source, 'keyword' => $keyword, 'location' => $location, 'count' => $count, 'requested_by' => $by, 'lead_search_id' => $search?->id, 'wants' => $wants ?: null],
            self::most($source, $count), fn (float $most) => $this->apify->start($source, $keyword, $count, $location, $most));
    }

    /**
     * Anything that costs money at Apify goes through here: it reserves the most it may cost
     * inside the month's limit, and only then starts.
     *
     * @param array<string,mixed> $row what the run is, for scrape_jobs
     * @param \Closure(float): string $start gives Apify's run id
     *
     * @throws RuntimeException with the sentence to show
     */
    public function paid(array $row, float $most, \Closure $start): ScrapeJob
    {
        if (LeadSearchSetting::key() === '') {
            throw new RuntimeException("Apify's key is not set. An admin enters it on Lead search.");
        }
        $limit = LeadSearchSetting::row()->month_limit_usd;
        if ($limit === null) {
            throw new RuntimeException('Set the most to spend in a month first.');
        }

        // One at a time, or two could both fit under the limit and not together.
        $job = Cache::lock('lead-search', 30)->block(10, function () use ($row, $most, $limit) {
            if (round(self::spent() + $most, 4) > $limit) {
                throw new RuntimeException(sprintf('This search could cost $%.2f, and only $%.2f of the month\'s $%.2f is left.', $most, max(0, $limit - self::spent()), $limit));
            }

            return ScrapeJob::create(['job_id' => (string) Str::uuid(), 'max_usd' => $most, 'status' => ScrapeJob::STATUS_RUNNING, 'started_at' => now()] + $row);
        });

        try {
            $job->update(['run_id' => $start($most)]);
        } catch (ApifyRefused $e) {
            $this->failed($job, $e->getMessage(), 0);
        } catch (\Throwable) {
            $this->failed($job, 'Apify did not answer. It may have run, so its cost counts and it is not tried again.');
        }

        return $job;
    }

    /** What the schedule starts now. A search that doesn't fit waits for its next time. */
    public function startDue(): void
    {
        if (! LeadSearchSetting::row()->on) {
            return;
        }
        foreach (LeadSearch::query()->where('on', true)->where('next_at', '<=', now())->orderBy('next_at')->get() as $search) {
            $search->update(['next_at' => $search->after(now())]);
            try {
                $this->start($search->source, $search->keyword, $search->location, $search->count, null, $search, (array) $search->wants);
            } catch (RuntimeException $e) {
                ScrapeJob::create(['job_id' => (string) Str::uuid(), 'source' => $search->source, 'keyword' => $search->keyword, 'location' => $search->location, 'count' => $search->count,
                    'lead_search_id' => $search->id, 'max_usd' => 0, 'spent_usd' => 0, 'status' => ScrapeJob::STATUS_FAILED, 'started_at' => now(), 'finished_at' => now(), 'error' => $e->getMessage()]);
            }
        }
    }

    /** Take in what finished. */
    public function follow(): void
    {
        foreach (ScrapeJob::query()->where('status', ScrapeJob::STATUS_RUNNING)->whereNull('kind')->whereNotNull('max_usd')->get() as $job) {
            Cache::lock("lead-search:{$job->id}", 280)->get(fn () => $this->look($job->refresh()));
        }
    }

    private function look(ScrapeJob $job): void
    {
        if ($job->status !== ScrapeJob::STATUS_RUNNING) {
            return;
        }
        if ($job->run_id === null) {
            if ($job->started_at->lt(now()->subMinutes(10))) {
                $this->failed($job, 'The search was cut off while starting. Its cost counts, and it is not tried again.');
            }

            return;
        }
        try {
            $run = $this->apify->run($job->run_id);
            if (! $run['over']) {
                if ($job->started_at->lt(now()->subHours(self::GIVE_UP_HOURS))) {
                    $this->failed($job, 'Apify did not finish.');
                }

                return;
            }
            // Also from a run that stopped at its limit: what it found is paid for.
            $found = $this->scraper->ingest($job->source, $job->keyword, $this->apify->found($job->source, $run['dataset'], (int) $job->count), $job->location, search: true, wants: (array) $job->wants);
            $bad = ! $run['well'] && $found['created'] + $found['duplicates'] === 0;
            $job->update(['status' => $bad ? ScrapeJob::STATUS_FAILED : ScrapeJob::STATUS_DONE, 'finished_at' => now(), 'spent_usd' => $run['usd'], 'error' => $bad ? 'Apify stopped the search and found nothing.' : null,
                'created_leads' => $found['created'], 'duplicate_leads' => $found['duplicates'], 'skipped_leads' => $found['skipped']]);
        } catch (\Throwable $e) {
            report($e);
            if ($job->started_at->lt(now()->subHours(self::GIVE_UP_HOURS))) {
                $this->failed($job, 'What Apify found could not be read.');
            }
        }
    }

    private function failed(ScrapeJob $job, string $why, ?float $spent = null): void
    {
        $job->update(['status' => ScrapeJob::STATUS_FAILED, 'finished_at' => now(), 'error' => $why, 'spent_usd' => $spent]);
    }
}
