<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Instagram Graph API client.
 *   Requires a Business/Creator IG account linked to a Facebook Page,
 *   plus a long-lived Page Access Token with these scopes:
 *     instagram_basic, instagram_manage_insights, pages_show_list, pages_read_engagement.
 *
 * Env:
 *   IG_USER_ID            (numeric Instagram user id from Graph)
 *   META_GRAPH_VERSION    (default v19.0)
 *   META_PAGE_ACCESS_TOKEN
 */
final class InstagramService
{
    private string $token;
    private string $igUserId;
    private string $base;

    public function __construct()
    {
        $this->token    = (string) config('services.instagram.access_token');
        $this->igUserId = (string) config('services.instagram.user_id');
        $version        = (string) config('services.instagram.api_version', 'v19.0');
        $this->base     = "https://graph.facebook.com/{$version}";
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && $this->igUserId !== '';
    }

    private function ensureConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException(
                'Instagram is not configured. Set IG_USER_ID and META_PAGE_ACCESS_TOKEN in .env'
            );
        }
    }

    /** Profile-level fields including follower count. */
    public function profile(): array
    {
        $this->ensureConfigured();
        return $this->get("/{$this->igUserId}", [
            'fields' => 'id,username,name,biography,followers_count,follows_count,media_count,profile_picture_url',
        ]);
    }

    /**
     * Recent media (up to ~100 per page). Each item includes basic engagement counts.
     */
    public function media(int $limit = 50): array
    {
        $this->ensureConfigured();
        return $this->get("/{$this->igUserId}/media", [
            'fields' => 'id,caption,media_type,media_url,permalink,timestamp,like_count,comments_count,thumbnail_url',
            'limit'  => $limit,
        ]);
    }

    /**
     * Insights for a single media item. The supported metric set differs by media_type:
     *   IMAGE/CAROUSEL_ALBUM: impressions, reach, engagement, saved
     *   VIDEO/REELS:          impressions, reach, plays, saved, video_views
     */
    public function insights(string $mediaId, string $mediaType): array
    {
        $this->ensureConfigured();
        $isVideo = in_array(strtoupper($mediaType), ['VIDEO', 'REELS', 'REEL'], true);
        $metric  = $isVideo
            ? 'reach,impressions,plays,saved,video_views'
            : 'reach,impressions,engagement,saved';

        try {
            return $this->get("/{$mediaId}/insights", ['metric' => $metric]);
        } catch (\Throwable $e) {
            // Insights aren't always available (older posts, deleted, etc.) — don't kill the sync.
            Log::info('instagram.insights_skipped', ['media_id' => $mediaId, 'reason' => $e->getMessage()]);
            return ['data' => []];
        }
    }

    private function get(string $path, array $query): array
    {
        $query['access_token'] = $this->token;
        try {
            $r = Http::acceptJson()->timeout(20)->get($this->base . $path, $query)->throw();
            return $r->json() ?? [];
        } catch (RequestException $e) {
            $body = $e->response?->body() ?? $e->getMessage();
            Log::warning('instagram.api_failed', ['path' => $path, 'body' => $body]);
            throw new RuntimeException('Instagram API error: ' . $body);
        }
    }

    /**
     * Pull a normalized "metric" object from an insights response.
     * Returns ['reach' => N, 'impressions' => N, 'plays' => N|null, ...] best-effort.
     */
    public static function flattenInsights(array $insights): array
    {
        $out = [];
        foreach (($insights['data'] ?? []) as $row) {
            $name  = $row['name']   ?? null;
            $value = $row['values'][0]['value'] ?? null;
            if ($name) $out[$name] = $value;
        }
        return $out;
    }
}
