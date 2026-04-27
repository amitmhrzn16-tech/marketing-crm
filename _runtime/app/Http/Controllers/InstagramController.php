<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ContentSchedule;
use App\Models\InstagramProfile;
use App\Services\ApifyService;
use App\Services\InstagramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstagramController extends Controller
{
    /** Auto-refresh threshold for the dashboard (minutes). */
    private const STALE_AFTER_MINUTES = 15;

    public function __construct(
        private readonly InstagramService $ig,
        private readonly ApifyService $apify,
    ) {}

    public function profile(): JsonResponse
    {
        if (!$this->ig->isConfigured()) {
            return response()->json(['configured' => false], 200);
        }
        try {
            return response()->json([
                'configured' => true,
                'profile'    => $this->ig->profile(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['configured' => true, 'error' => $e->getMessage()], 502);
        }
    }

    /**
     * Dashboard payload — own profile + competitors. Refreshes any row that's
     * older than STALE_AFTER_MINUTES, or every row when ?refresh=1.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $force = $request->boolean('refresh');

        $rows = InstagramProfile::orderBy('kind')->orderBy('handle')->get();
        foreach ($rows as $row) {
            if ($force || $this->isStale($row)) {
                $this->refreshRow($row);
            }
        }

        $rows = InstagramProfile::orderBy('kind')->orderBy('handle')->get();
        return response()->json([
            'apify_configured' => (string) config('services.apify.token') !== '',
            'own'         => $rows->firstWhere('kind', InstagramProfile::KIND_OWN),
            'competitors' => $rows->where('kind', InstagramProfile::KIND_COMPETITOR)->values(),
        ]);
    }

    public function setOwnHandle(Request $request): JsonResponse
    {
        $data = $request->validate(['handle' => 'required|string|max:64']);
        $handle = ltrim(trim($data['handle']), '@');

        InstagramProfile::where('kind', InstagramProfile::KIND_OWN)->delete();

        $row = InstagramProfile::updateOrCreate(
            ['handle' => $handle],
            ['kind' => InstagramProfile::KIND_OWN],
        );
        $this->refreshRow($row);

        return response()->json($row->fresh());
    }

    public function addCompetitor(Request $request): JsonResponse
    {
        $data = $request->validate(['handle' => 'required|string|max:64']);
        $handle = ltrim(trim($data['handle']), '@');

        $row = InstagramProfile::firstOrCreate(
            ['handle' => $handle],
            ['kind' => InstagramProfile::KIND_COMPETITOR],
        );

        if ($row->kind !== InstagramProfile::KIND_COMPETITOR) {
            return response()->json(['message' => 'Handle already tracked as own profile.'], 422);
        }

        $this->refreshRow($row);
        return response()->json($row->fresh(), 201);
    }

    public function removeCompetitor(InstagramProfile $profile): JsonResponse
    {
        abort_if($profile->kind !== InstagramProfile::KIND_COMPETITOR, 422, 'Not a competitor row.');
        $profile->delete();
        return response()->json(['ok' => true]);
    }

    /**
     * Pull recent IG posts + their insights, then match each post by `permalink`
     * to a content_schedules.post_url and update reach/likes/comments/shares.
     */
    public function syncMedia(): JsonResponse
    {
        if (!$this->ig->isConfigured()) {
            abort(422, 'Instagram is not configured. See README.');
        }

        try {
            $media = $this->ig->media(50);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }

        $items = $media['data'] ?? [];
        $report = [];
        $matched = 0;

        foreach ($items as $m) {
            $permalink = $m['permalink'] ?? null;
            $insights  = $this->ig->insights($m['id'], $m['media_type'] ?? 'IMAGE');
            $flat      = InstagramService::flattenInsights($insights);

            $reach     = (int) ($flat['reach']        ?? 0);
            $impr      = (int) ($flat['impressions']  ?? 0);
            $plays     = $flat['plays'] ?? $flat['video_views'] ?? null;
            $likes     = (int) ($m['like_count']     ?? 0);
            $comments  = (int) ($m['comments_count'] ?? 0);

            $entry = [
                'ig_id'     => $m['id'],
                'permalink' => $permalink,
                'caption'   => mb_strimwidth((string) ($m['caption'] ?? ''), 0, 80, '…'),
                'reach'     => $reach,
                'impressions' => $impr,
                'plays'     => $plays,
                'likes'     => $likes,
                'comments'  => $comments,
                'matched_schedule_id' => null,
                'previous_reach'      => null,
                'reach_delta'         => null,
            ];

            if ($permalink) {
                $sched = ContentSchedule::where('post_url', $permalink)->first();
                if ($sched) {
                    $previousReach = (int) ($sched->actual_reach ?? 0);
                    $sched->update([
                        'actual_reach'           => $reach,
                        'likes'                  => $likes,
                        'comments'               => $comments,
                        'metrics_last_synced_at' => now(),
                    ]);
                    $entry['matched_schedule_id'] = $sched->id;
                    $entry['previous_reach']     = $previousReach;
                    $entry['reach_delta']        = $reach - $previousReach;
                    $matched++;
                }
            }

            $report[] = $entry;
        }

        usort($report, fn ($a, $b) => $b['reach'] <=> $a['reach']);

        return response()->json([
            'synced_at'   => now()->toIso8601String(),
            'posts_seen'  => count($items),
            'matched'     => $matched,
            'unmatched'   => count($items) - $matched,
            'report'      => $report,
        ]);
    }

    private function isStale(InstagramProfile $row): bool
    {
        return !$row->last_synced_at
            || $row->last_synced_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }

    private function refreshRow(InstagramProfile $row): void
    {
        try {
            $snap = $this->apify->instagramProfile($row->handle);
            $row->forceFill([
                'full_name'       => $snap['full_name'],
                'biography'       => $snap['biography'],
                'profile_pic_url' => $snap['profile_pic_url'],
                'is_verified'     => $snap['is_verified'],
                'followers'       => $snap['followers'],
                'follows'         => $snap['follows'],
                'posts_count'     => $snap['posts_count'],
                'last_synced_at'  => now(),
                'last_error'      => null,
            ])->save();
        } catch (\Throwable $e) {
            $row->forceFill([
                'last_synced_at' => now(),
                'last_error'     => mb_substr($e->getMessage(), 0, 500),
            ])->save();
        }
    }
}
