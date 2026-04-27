<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ContentSchedule;
use App\Services\ApifyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class FetchInstagramPostMetricsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries   = 2;

    public function __construct(public int $scheduleId) {}

    public function handle(ApifyService $apify): void
    {
        $schedule = ContentSchedule::find($this->scheduleId);
        if (!$schedule || !$schedule->post_url) return;

        try {
            $m = $apify->instagramPostMetrics($schedule->post_url);
        } catch (\Throwable $e) {
            Log::warning('ig_post_metrics.failed', [
                'schedule_id' => $this->scheduleId,
                'error'       => $e->getMessage(),
            ]);
            return;
        }

        if (!($m['ok'] ?? false)) return;

        $schedule->forceFill([
            'actual_reach'           => $m['reach']    ?? $schedule->actual_reach,
            'likes'                  => $m['likes']    ?? $schedule->likes,
            'comments'               => $m['comments'] ?? $schedule->comments,
            'shares'                 => $m['shares']   ?? $schedule->shares,
            'metrics_last_synced_at' => now(),
        ])->saveQuietly();
    }
}
