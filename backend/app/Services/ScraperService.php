<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Jobs\ScrapeLeadsJob;
use App\Models\Lead;
use App\Models\ScrapeJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * OpenClaw integration façade.
 *
 * Responsibilities:
 *  - Queue keyword-based scrape jobs for each platform.
 *  - Normalize & ingest scraper payloads into `leads` with a duplication guard.
 */
final class ScraperService
{
    public const SOURCES = ['tiktok', 'instagram', 'facebook', 'maps'];

    /**
     * Dispatch a scrape request. The actual HTTP call to OpenClaw happens in the job
     * so that it runs on the queue and can retry on failure.
     */
    public function dispatch(string $source, string $keyword, ?int $requestedBy = null): string
    {
        $source = strtolower($source);
        if (!in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException("Unsupported scraper source: {$source}");
        }

        $jobId = (string) \Illuminate\Support\Str::uuid();

        ScrapeJob::create([
            'id'           => $jobId,
            'source'       => $source,
            'keyword'      => $keyword,
            'status'       => 'queued',
            'requested_by' => $requestedBy,
        ]);

        ScrapeLeadsJob::dispatch($source, $keyword, $jobId, $requestedBy)
            ->onQueue('scrapers');

        Log::info('scraper.dispatched', compact('source', 'keyword', 'jobId', 'requestedBy'));

        return $jobId;
    }

    /**
     * Called by the job with the normalized OpenClaw response.
     *
     * @param array<int, array{
     *   name?:string|null,
     *   email?:string|null,
     *   phone?:string|null,
     *   source_handle?:string|null,
     *   raw?:array|null
     * }> $records
     *
     * @return array{created:int, duplicates:int, skipped:int}
     */
    public function ingest(string $source, string $keyword, array $records): array
    {
        $created = $duplicates = $skipped = 0;

        foreach ($records as $row) {
            $email = $this->normalizeEmail($row['email'] ?? null);
            $phone = $this->normalizePhone($row['phone'] ?? null);

            // Need *something* to identify a lead.
            if (!$email && !$phone && empty($row['name'])) {
                $skipped++;
                continue;
            }

            // Lead Duplication Guard — prefer email, fall back to phone.
            // firstOrCreate is wrapped in a transaction so the unique constraint
            // never leaks a race-condition duplicate.
            $key = $email ? ['email' => $email] : ['phone' => $phone];

            try {
                DB::transaction(function () use ($key, $row, $source, $keyword, $email, $phone, &$created, &$duplicates) {
                    $lead = Lead::query()->where($key)->lockForUpdate()->first();

                    if ($lead) {
                        $duplicates++;
                        // Enrich existing record with any previously-missing fields.
                        $lead->fill(array_filter([
                            'phone'          => $lead->phone ?: $phone,
                            'email'          => $lead->email ?: $email,
                            'name'           => $lead->name ?: ($row['name'] ?? null),
                            'source_handle'  => $lead->source_handle ?: ($row['source_handle'] ?? null),
                        ]))->save();
                        return;
                    }

                    Lead::create([
                        'name'                 => $row['name'] ?? 'Unknown',
                        'email'                => $email,
                        'phone'                => $phone,
                        'source'               => $source,
                        'source_handle'        => $row['source_handle'] ?? null,
                        'scrape_keyword'       => $keyword,
                        'raw_scraped_payload'  => $row['raw'] ?? $row,
                        'status'               => LeadStatus::New,
                    ]);
                    $created++;
                });
            } catch (\Throwable $e) {
                Log::warning('scraper.ingest_failed', [
                    'source' => $source, 'keyword' => $keyword, 'error' => $e->getMessage(),
                ]);
                $skipped++;
            }
        }

        return compact('created', 'duplicates', 'skipped');
    }

    private function normalizeEmail(?string $email): ?string
    {
        if (!$email) return null;
        $email = strtolower(trim($email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function normalizePhone(?string $phone): ?string
    {
        if (!$phone) return null;
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        return strlen($digits) >= 7 ? $digits : null;
    }
}
