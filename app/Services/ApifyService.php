<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeadSearchSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Apify runs the searches for shops, and reads the public Instagram numbers.
 *
 * A search is started, asked after, and its finds fetched, so its cost is
 * known. The key goes in a header, never in an address that a log could keep.
 */
final class ApifyService
{
    /** The most one look at a public Instagram page or post may cost, in dollars. */
    private const LOOK_USD = 0.05;

    private function http(?string $key = null, int $timeout = 30): PendingRequest
    {
        return Http::baseUrl((string) config('services.apify.url'))->acceptJson()->withToken($key ?? LeadSearchSetting::key())->timeout($timeout);
    }

    private function actor(string $source): string
    {
        $actor = (string) config("services.apify.actors.{$source}");
        if ($actor === '') {
            throw new InvalidArgumentException("No Apify actor configured for source: {$source}");
        }

        return str_replace('/', '~', $actor);
    }

    /** Whose key is it? @return array{plan: string, used_usd: ?float, included_usd: ?float} */
    public function account(string $key): array
    {
        $me = $this->http($key, 20)->get('/users/me');
        if (in_array($me->status(), [401, 403, 404], true)) {
            throw new ApifyRefused('Apify refused the key.');
        }
        $me->throw();
        $limits = $this->http($key, 20)->get('/users/me/limits');

        return [
            'plan' => (string) ($me->json('data.plan.id') ?? ''),
            'used_usd' => is_numeric($u = $limits->json('data.current.monthlyUsageUsd')) ? round((float) $u, 2) : null,
            'included_usd' => is_numeric($m = $me->json('data.plan.monthlyUsageCreditsUsd')) ? round((float) $m, 2) : null,
        ];
    }

    /** Start a search that Apify itself stops at $most dollars. Returns the run's id. */
    public function start(string $source, string $keyword, int $count, ?string $location, float $most): string
    {
        return $this->launch($source, $this->buildInput($source, $keyword, $count, $location), $count, $most);
    }

    /** The public numbers of these pages, with each page's last posts. */
    public function startNumbers(string $source, array $handles, int $posts, float $most): string
    {
        return match ($source) {
            // One result a page, with its last posts inside.
            'instagram' => $this->launch('instagram', ['directUrls' => array_map(fn ($h) => "https://www.instagram.com/{$h}/", $handles), 'resultsType' => 'details', 'resultsLimit' => 1, 'addParentData' => false], count($handles), $most),
            // One result a video.
            'tiktok' => $this->launch('tiktok_pages', ['profiles' => array_values($handles), 'resultsPerPage' => $posts, 'profileScrapeSections' => ['videos'], 'profileSorting' => 'latest', 'excludePinnedPosts' => true,
                'shouldDownloadVideos' => false, 'shouldDownloadCovers' => false], count($handles) * $posts, $most),
            default => throw new InvalidArgumentException("No numbers from: {$source}"),
        };
    }

    /** The public comments under these posts, without the replies. */
    public function startComments(string $source, array $urls, int $each, float $most): string
    {
        return match ($source) {
            'instagram' => $this->launch('instagram_comments', ['directUrls' => array_values($urls), 'resultsLimit' => $each], count($urls) * $each, $most),
            'tiktok' => $this->launch('tiktok_comments', ['postURLs' => array_values($urls), 'commentsPerPost' => $each, 'maxRepliesPerComment' => 0], count($urls) * $each, $most),
            default => throw new InvalidArgumentException("No comments from: {$source}"),
        };
    }

    /** What a run brought, as Apify gives it. @return list<array<string,mixed>> */
    public function items(string $dataset, int $most): array
    {
        return array_values(array_filter($this->http(timeout: 60)->get('/datasets/'.rawurlencode($dataset).'/items', ['clean' => 'true', 'limit' => $most])->throw()->json() ?? [], 'is_array'));
    }

    /** Comments name people, so Apify's copy goes as soon as it is read. */
    public function forget(string $dataset): void
    {
        try {
            $this->http(timeout: 15)->delete('/datasets/'.rawurlencode($dataset));
        } catch (\Throwable) {
            // Apify deletes it by itself after some days.
        }
    }

    private function launch(string $actor, array $input, int $count, float $most): string
    {
        $r = $this->http()->withQueryParameters(['maxTotalChargeUsd' => $most, 'maxItems' => $count, 'timeout' => 900])
            ->post('/acts/'.$this->actor($actor).'/runs', $input);
        if ($r->clientError()) {
            throw new ApifyRefused(match ($r->status()) {
                401, 403 => 'Apify refused the key.',
                402 => "Apify says this month's credit is used up.",
                429 => 'Apify is busy. Try again later.',
                default => 'Apify did not take this search.',
            });
        }

        return (string) ($r->throw()->json('data.id') ?: throw new RuntimeException('Apify gave no run.'));
    }

    /** @return array{over: bool, well: bool, usd: ?float, dataset: string} */
    public function run(string $id): array
    {
        $d = $this->http()->get('/actor-runs/'.rawurlencode($id))->throw()->json('data');

        return [
            'over' => in_array($d['status'] ?? '', ['SUCCEEDED', 'FAILED', 'ABORTED', 'TIMED-OUT'], true),
            'well' => ($d['status'] ?? '') === 'SUCCEEDED',
            'usd' => is_numeric($d['usageTotalUsd'] ?? null) ? (float) $d['usageTotalUsd'] : null,
            'dataset' => (string) ($d['defaultDatasetId'] ?? ''),
        ];
    }

    /** What a run found, as ScraperService::ingest() takes it: businesses only. */
    public function found(string $source, string $dataset, int $most): array
    {
        $items = $this->http(timeout: 60)->get('/datasets/'.rawurlencode($dataset).'/items', ['clean' => 'true', 'limit' => $most])->throw()->json() ?? [];

        return array_values(array_map(fn (array $i) => $this->normalize($source, $i), array_filter($items, fn ($i) => is_array($i) && $this->isBusiness($source, $i))));
    }

    /** Not a closed shop, and on Instagram not a private person. */
    private function isBusiness(string $source, array $i): bool
    {
        return match ($source) {
            'maps' => ! ($i['permanentlyClosed'] ?? false),
            'instagram' => ! ($i['private'] ?? false) && (($i['isBusinessAccount'] ?? false) || ! empty($i['businessCategoryName'])),
            default => true,
        };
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
                'skipClosedPlaces'           => true,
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
                'bio_link'      => $item['website'] ?? null,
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
        if (LeadSearchSetting::key() === '') {
            throw new RuntimeException("Apify's key is not set.");
        }

        $items = $this->http(timeout: 280)->withQueryParameters(['maxTotalChargeUsd' => self::LOOK_USD])
            ->post('/acts/'.$this->actor('instagram').'/run-sync-get-dataset-items', [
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
        if (LeadSearchSetting::key() === '') {
            throw new RuntimeException("Apify's key is not set.");
        }

        $items = $this->http(timeout: 280)->withQueryParameters(['maxTotalChargeUsd' => self::LOOK_USD])
            ->post('/acts/'.$this->actor('instagram').'/run-sync-get-dataset-items', [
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
