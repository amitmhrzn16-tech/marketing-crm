<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContentSchedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Syncs day-wise reach / likes / comments for published posts.
 * Re-uses OpenClaw's metrics endpoint; gracefully records a zero result
 * when the scraper is not configured so the UI keeps rendering.
 */
final class ContentMetricsService
{
    /**
     * @return array{ok:bool, reach?:int, likes?:int, comments?:int, error?:string}
     */
    public function sync(ContentSchedule $schedule): array
    {
        $base = (string) config('services.openclaw.base_url');
        $key  = (string) config('services.openclaw.api_key');

        if ($base === '') {
            return ['ok' => false, 'error' => 'OpenClaw not configured.'];
        }

        try {
            $resp = Http::withToken($key)
                ->acceptJson()
                ->timeout(15)
                ->retry(2, 300, throw: false)
                ->post(rtrim($base, '/') . '/metrics', [
                    'platform'  => $schedule->platform,
                    'post_id'   => $schedule->id,
                    'title'     => $schedule->title,
                    'date'      => $schedule->scheduled_date->toDateString(),
                ])
                ->throw();

            $data = $resp->json();

            $schedule->forceFill([
                'actual_reach'           => (int) ($data['reach']    ?? 0),
                'likes'                  => (int) ($data['likes']    ?? 0),
                'comments'               => (int) ($data['comments'] ?? 0),
                'shares'                 => (int) ($data['shares']   ?? 0),
                'metrics_last_synced_at' => now(),
            ])->save();

            return [
                'ok'       => true,
                'reach'    => (int) $schedule->actual_reach,
                'likes'    => (int) $schedule->likes,
                'comments' => (int) $schedule->comments,
            ];
        } catch (ConnectionException $e) {
            return $this->fail('Metrics API is unreachable.', $e);
        } catch (\Throwable $e) {
            return $this->fail('Unexpected metrics error.', $e);
        }
    }

    private function fail(string $message, \Throwable $e): array
    {
        Log::warning('content_metrics.sync_failed', [
            'message' => $message, 'error' => $e->getMessage(),
        ]);
        return ['ok' => false, 'error' => $message];
    }
}
