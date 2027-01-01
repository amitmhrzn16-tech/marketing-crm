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

    /**
     * Another business account's public numbers and last posts, by Meta's own Business Discovery:
     * free, and the way Meta allows. null when Meta has no such business or creator account.
     *
     * @throws MetaRefused when the token doesn't work, so that nobody asks for the rest
     */
    public function other(string $handle, int $posts = 12): ?array
    {
        $this->ensureConfigured();
        if (! preg_match('/^[a-z0-9._]{1,30}$/i', $handle)) {
            return null;
        }
        $version = (string) config('services.meta_ads.api_version', 'v26.0');
        $r = Http::acceptJson()->timeout(20)->withToken($this->token)->get("https://graph.facebook.com/{$version}/{$this->igUserId}", [
            'fields' => "business_discovery.username({$handle}){username,followers_count,media_count,media.limit({$posts}){permalink,timestamp,caption,like_count,comments_count,view_count}}",
        ]);
        // 190 and 10 and 200 are about the token; 4, 17 and 32 are about asking too often.
        if (in_array((int) $r->json('error.code'), [190, 102, 10, 200, 4, 17, 32], true)) {
            throw new MetaRefused(in_array((int) $r->json('error.code'), [4, 17, 32], true) ? 'Meta says to wait: too many questions this hour.' : 'Meta refused the Instagram token. Renew it on Connections.');
        }
        if ($r->serverError()) {
            $r->throw();
        }

        return $r->successful() ? $r->json('business_discovery') : null;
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
