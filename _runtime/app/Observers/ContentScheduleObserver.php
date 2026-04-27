<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\FetchInstagramPostMetricsJob;
use App\Models\ContentSchedule;

/**
 * When a creator submits/edits a schedule and the post_url points at an
 * Instagram post, queue an Apify fetch to populate reach / likes / comments.
 *
 * Fires on `created` (new schedule already has a post_url) and on `updated`
 * (post_url was just added or changed). Idempotent — repeat fires just
 * overwrite the latest snapshot.
 */
final class ContentScheduleObserver
{
    public function created(ContentSchedule $schedule): void
    {
        if ($this->isInstagramPost($schedule->post_url)) {
            FetchInstagramPostMetricsJob::dispatch($schedule->id);
        }
    }

    public function updated(ContentSchedule $schedule): void
    {
        if ($schedule->wasChanged('post_url') && $this->isInstagramPost($schedule->post_url)) {
            FetchInstagramPostMetricsJob::dispatch($schedule->id);
        }
    }

    private function isInstagramPost(?string $url): bool
    {
        return $url !== null
            && preg_match('~^https?://(www\.)?instagram\.com/(p|reel|tv)/[\w-]+~i', $url) === 1;
    }
}
