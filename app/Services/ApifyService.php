<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Apify integration. Replaces or supplements the OpenClaw scraper.
 *
 * Uses the synchronous `run-sync-get-dataset-items` endpoint so the
 * queue job stays a single HTTP call (no separate poll loop).
 */
final class ApifyService
{
    private const ENDPOINT = 'https://api.apify.com/v2/acts/%s/run-sync-get-dataset-items';

    /**
     * @return array<int, array{name?:?string, email?:?string, phone?:?string, source_handle?:?string,
     *                          location_label?:?string, city?:?string, country?:?string,
     *                          latitude?:?float, longitude?:?float, raw:array}>
     */
    public function runActor(string $source, string $keyword, int $limit = 100, ?string $location = null): array
    {
        $actor = (string) config("services.apify.actors.{$source}");
        if ($actor === '') {
            throw new InvalidArgumentException("No Apify actor configured for source: {$source}");
        }

        $token = (string) config('services.apify.token');
        if ($token === '') {
            throw new RuntimeException('Apify is not configured (APIFY_TOKEN missing).');
        }

        $url   = sprintf(self::ENDPOINT, str_replace('/', '~', $actor)) . '?token=' . urlencode($token);
        $input = $this->buildInput($source, $keyword, $limit, $location);

        $items = Http::acceptJson()
            ->timeout(280)
            ->post($url, $input)
            ->throw()
            ->json() ?? [];

        return array_map(fn (array $item) => $this->normalize($source, $item), $items);
    }

    /**
     * Per-source actor input. Override actor IDs via env to swap actors
     * without code changes. `$location` is a free-form place string
     * ("Kathmandu, Nepal") that each actor handles in its native way.
     */
    private function buildInput(string $source, string $keyword, int $limit, ?string $location = null): array
    {
        $loc = $location ? trim($location) : null;

        return match ($source) {
            // For lead-gen we want business *accounts*, not random posts.
            // `search` + `searchType=user` returns Instagram users matching the
            // free-form term; `resultsType=details` enriches each with full
            // profile data (bio, followers, business email/phone). A multi-word
            // keyword + location works directly here, unlike hashtags which
            // require a single token.
            'instagram' => [
                'search'       => trim($keyword . ($loc ? " {$loc}" : '')),
                'searchType'   => 'user',
                'searchLimit'  => $limit,
                'resultsType'  => 'details',
                'resultsLimit' => 1,
                'addParentData' => false,
            ],
            // TikTok actor accepts a `location` country/city hint.
            'tiktok' => array_filter([
                'hashtags'        => [ltrim($keyword, '#')],
                'resultsPerPage'  => $limit,
                'shouldDownloadVideos' => false,
                'location'        => $loc,
            ]),
            'facebook' => [
                'searchQuery'  => $loc ? "{$keyword} {$loc}" : $keyword,
                'resultsLimit' => $limit,
            ],
            // Google Maps — `locationQuery` does internal geocoding and constrains
            // results to that area, which is exactly what users expect.
            'maps' => array_filter([
                'searchStringsArray'         => [$keyword],
                'maxCrawledPlacesPerSearch'  => $limit,
                'language'                   => 'en',
                'locationQuery'              => $loc,
            ]),
            'linkedin' => array_filter([
                'searchQueries' => [$keyword],
                'maxItems'      => $limit,
                'geolocations'  => $loc ? [$loc] : null,
            ]),
            default => [
                'keyword'  => $keyword,
                'limit'    => $limit,
                'location' => $loc,
            ],
        };
    }

    /**
     * Reduce each platform's idiosyncratic shape to the contact + location tuple
     * expected by ScraperService::ingest().
     */
    private function normalize(string $source, array $item): array
    {
        return match ($source) {
            'instagram' => (function () use ($item) {
                $handle = $item['username'] ?? ($item['ownerUsername'] ?? null);
                $bio    = $item['biography'] ?? null;
                return [
                    'name'          => $item['fullName']
                        ?? $item['ownerFullName']
                        ?? $item['businessName']
                        ?? null,
                    'email'         => $item['businessEmail']
                        ?? $item['publicEmail']
                        ?? $this->extractEmail($bio ?? ''),
                    'phone'         => $item['businessPhoneNumber']
                        ?? $item['publicPhoneNumber']
                        ?? $this->extractPhone($bio ?? ''),
                    'source_handle' => $handle,
                    'profile_url'   => $handle ? "https://www.instagram.com/{$handle}/" : null,
                    'bio'           => $bio,
                    'bio_link'      => $item['externalUrl']
                        ?? $item['externalUrlShimmed']
                        ?? ($item['externalUrls'][0]['url'] ?? null),
                    'location_label'=> $item['businessAddress']['street_address']
                        ?? ($item['locationName'] ?? null),
                    'city'          => $item['businessAddress']['city_name']    ?? null,
                    'country'       => $item['businessAddress']['country_code'] ?? null,
                    'latitude'      => $item['latitude']  ?? null,
                    'longitude'     => $item['longitude'] ?? null,
                    'raw'           => $item,
                ];
            })(),
            'tiktok' => (function () use ($item) {
                $author = $item['authorMeta'] ?? [];
                $handle = $author['name'] ?? null;
                $bio    = $author['signature'] ?? null;
                return [
                    'name'          => $author['nickName'] ?? null,
                    'email'         => $this->extractEmail($bio ?? ''),
                    'phone'         => $this->extractPhone($bio ?? ''),
                    'source_handle' => $handle,
                    'profile_url'   => $handle ? "https://www.tiktok.com/@{$handle}" : null,
                    'bio'           => $bio,
                    'bio_link'      => $author['bioLink']['link']
                        ?? ($author['bioLink'] ?? null),
                    'location_label'=> $item['locationCreated'] ?? ($author['region'] ?? null),
                    'city'          => null,
                    'country'       => $author['region'] ?? null,
                    'latitude'      => null,
                    'longitude'     => null,
                    'raw'           => $item,
                ];
            })(),
            'facebook' => (function () use ($item) {
                $handle = $item['username'] ?? ($item['pageId'] ?? null);
                $url    = $item['url'] ?? $item['pageUrl'] ?? ($handle ? "https://www.facebook.com/{$handle}" : null);
                $bio    = $item['intro'] ?? ($item['about'] ?? ($item['description'] ?? null));
                return [
                    'name'          => $item['name'] ?? $item['title'] ?? null,
                    'email'         => $item['email'] ?? ($item['emails'][0] ?? $this->extractEmail($bio ?? '')),
                    'phone'         => $item['phone'] ?? ($item['phones'][0] ?? $this->extractPhone($bio ?? '')),
                    'source_handle' => $handle ?? $url,
                    'profile_url'   => $url,
                    'bio'           => $bio,
                    'bio_link'      => $item['website']
                        ?? ($item['websites'][0] ?? null),
                    'location_label'=> $item['address'] ?? ($item['location'] ?? null),
                    'city'          => $item['city']     ?? null,
                    'country'       => $item['country']  ?? null,
                    'latitude'      => $item['latitude'] ?? null,
                    'longitude'     => $item['longitude']?? null,
                    'raw'           => $item,
                ];
            })(),
            'maps' => [
                'name'          => $item['title'] ?? null,
                'email'         => $item['emails'][0] ?? null,
                'phone'         => $item['phone'] ?? ($item['phoneUnformatted'] ?? null),
                'source_handle' => $item['url'] ?? ($item['placeId'] ?? null),
                'profile_url'   => $item['url'] ?? null,
                'location_label'=> $item['address'] ?? null,
                'city'          => $item['city']        ?? null,
                'country'       => $item['countryCode'] ?? null,
                'latitude'      => $item['location']['lat'] ?? null,
                'longitude'     => $item['location']['lng'] ?? null,
                'raw'           => $item,
            ],
            'linkedin' => (function () use ($item) {
                $slug = $item['publicIdentifier'] ?? null;
                $url  = $item['profileUrl']
                    ?? ($slug ? "https://www.linkedin.com/in/{$slug}" : null);
                return [
                    'name'          => $item['fullName']
                        ?? trim(($item['firstName'] ?? '') . ' ' . ($item['lastName'] ?? ''))
                        ?: null,
                    'email'         => $item['email'] ?? null,
                    'phone'         => $item['phone'] ?? ($item['mobileNumber'] ?? null),
                    'source_handle' => $slug ?? $url,
                    'profile_url'   => $url,
                    'location_label'=> $item['geoLocation']['localizedName'] ?? ($item['location'] ?? null),
                    'city'          => null,
                    'country'       => $item['geoLocation']['country'] ?? null,
                    'latitude'      => null,
                    'longitude'     => null,
                    'raw'           => $item,
                ];
            })(),
            default => ['raw' => $item],
        };
    }

    private function extractEmail(?string $text): ?string
    {
        if (!$text) return null;
        return preg_match('/[\w.+-]+@[\w-]+\.[\w.-]+/', $text, $m) ? strtolower($m[0]) : null;
    }

    private function extractPhone(?string $text): ?string
    {
        if (!$text) return null;
        return preg_match('/\+?\d[\d\s().-]{6,}\d/', $text, $m) ? $m[0] : null;
    }

    /**
     * Fetch a single Instagram profile snapshot (followers / follows / posts_count).
     * Uses the same actor as lead scraping with `resultsType: details`.
     *
     * @return array{handle:string, full_name:?string, biography:?string,
     *               profile_pic_url:?string, is_verified:bool,
     *               followers:?int, follows:?int, posts_count:?int, raw:array}
     */
    public function instagramProfile(string $handle): array
    {
        $handle = ltrim(trim($handle), '@');
        $actor  = (string) config('services.apify.actors.instagram');
        $token  = (string) config('services.apify.token');

        if ($token === '' || $actor === '') {
            throw new \RuntimeException('Apify is not configured (APIFY_TOKEN / APIFY_ACTOR_INSTAGRAM).');
        }

        $url   = sprintf(self::ENDPOINT, str_replace('/', '~', $actor)) . '?token=' . urlencode($token);
        $items = Http::acceptJson()
            ->timeout(280)
            ->post($url, [
                'directUrls'   => ["https://www.instagram.com/{$handle}/"],
                'resultsType'  => 'details',
                'resultsLimit' => 1,
                'addParentData' => false,
            ])
            ->throw()
            ->json() ?? [];

        $row = $items[0] ?? [];

        return [
            'handle'          => $row['username'] ?? $handle,
            'full_name'       => $row['fullName']        ?? ($row['ownerFullName'] ?? null),
            'biography'       => $row['biography']       ?? null,
            'profile_pic_url' => $row['profilePicUrlHD'] ?? ($row['profilePicUrl'] ?? null),
            'is_verified'     => (bool) ($row['verified'] ?? $row['isVerified'] ?? false),
            'followers'       => isset($row['followersCount']) ? (int) $row['followersCount'] : null,
            'follows'         => isset($row['followsCount'])   ? (int) $row['followsCount']   : null,
            'posts_count'     => isset($row['postsCount'])     ? (int) $row['postsCount']     : null,
            'raw'             => $row,
        ];
    }

    /**
     * Fetch engagement metrics for a single Instagram post URL.
     *
     * @return array{ok:bool, reach:?int, likes:?int, comments:?int, shares:?int,
     *               video_views:?int, plays:?int, raw:array}
     */
    public function instagramPostMetrics(string $postUrl): array
    {
        $actor = (string) config('services.apify.actors.instagram');
        $token = (string) config('services.apify.token');

        if ($token === '' || $actor === '') {
            throw new \RuntimeException('Apify is not configured (APIFY_TOKEN / APIFY_ACTOR_INSTAGRAM).');
        }

        $url   = sprintf(self::ENDPOINT, str_replace('/', '~', $actor)) . '?token=' . urlencode($token);
        $items = Http::acceptJson()
            ->timeout(280)
            ->post($url, [
                'directUrls'   => [$postUrl],
                'resultsType'  => 'posts',
                'resultsLimit' => 1,
                'addParentData' => false,
            ])
            ->throw()
            ->json() ?? [];

        $row = $items[0] ?? null;
        if (!$row) {
            return ['ok' => false, 'reach' => null, 'likes' => null, 'comments' => null,
                    'shares' => null, 'video_views' => null, 'plays' => null, 'raw' => []];
        }

        // Apify's instagram-scraper does not expose `reach` (private metric).
        // We use videoViewCount/videoPlayCount as the closest public proxy for reach
        // on video posts, otherwise fall back to likes+comments engagement count.
        $likes    = isset($row['likesCount'])    ? (int) $row['likesCount']    : null;
        $comments = isset($row['commentsCount']) ? (int) $row['commentsCount'] : null;
        $views    = isset($row['videoViewCount']) ? (int) $row['videoViewCount'] : null;
        $plays    = isset($row['videoPlayCount']) ? (int) $row['videoPlayCount'] : null;

        return [
            'ok'          => true,
            'reach'       => $views ?? $plays,
            'likes'       => $likes,
            'comments'    => $comments,
            'shares'      => null, // not exposed by public Apify scrape
            'video_views' => $views,
            'plays'       => $plays,
            'raw'         => $row,
        ];
    }
}
