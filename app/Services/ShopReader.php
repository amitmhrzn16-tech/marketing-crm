<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadSearchSetting;
use App\Models\ScrapeJob;
use App\Models\ShopPage;
use App\Models\ShopScore;
use App\Support\DeliveryTalk;
use App\Support\ShopMarks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads what shops found as leads show in public on Instagram and TikTok: followers, likes,
 * views and the day of the last post, and then the comments under their most discussed posts.
 *
 * Paid through LeadSearches::paid(), so it stays inside the same monthly limit. Comments are
 * counted by what they say about delivery and then dropped: neither the words nor who wrote
 * them are saved, and Apify's copy is deleted. Nobody is messaged.
 */
class ShopReader
{
    public const SOURCES = ['instagram', 'tiktok'];

    /** Apify's prices a result, in dollars: what its pages said on 2 January 2027, on the free plan. */
    private const PRICE = ['numbers' => ['instagram' => 0.0027, 'tiktok' => 0.005], 'comments' => ['instagram' => 0.0026, 'tiktok' => 0.005]];

    private const START = 0.01;

    /** TikTok is paid by the video, so few: enough to see what is usual. */
    private const TIKTOK_POSTS = 6;

    /** Comments of one shop: Apify's free plan gives about 15 under an Instagram post. */
    private const POSTS = 3;

    private const COMMENTS = 15;

    public const MOST_SHOPS = 50;

    /** What a week brings by itself, from each site. */
    public const WEEKLY = 5;

    /** Stands in run_id when Meta is asked instead of Apify. */
    private const META = 'meta';

    private const AGAIN_DAYS = 30;

    private const GIVE_UP_HOURS = 3;

    public function __construct(private readonly ApifyService $apify, private readonly LeadSearches $paid, private readonly SlackNotifier $slack, private readonly InstagramService $meta) {}

    /** Instagram's numbers come free from Meta itself where its token is set. Apify isn't needed for them then. */
    public function free(string $kind, string $source): bool
    {
        return $kind === 'numbers' && $source === 'instagram' && $this->meta->isConfigured();
    }

    /** The most reading so many shops may cost. */
    public static function most(string $kind, string $source, int $shops): float
    {
        $results = $shops * match (true) {
            $kind === 'comments' => self::POSTS * self::COMMENTS,
            $source === 'tiktok' => self::TIKTOK_POSTS,
            default => 1,
        };

        return round(ceil((self::START + $results * self::PRICE[$kind][$source]) * 1.25 * 100) / 100, 2);
    }

    /** The shop's own pages, by the addresses kept with the lead. @return array<string,string> source => handle */
    public static function handlesOf(Lead $lead): array
    {
        $site = (array) $lead->site_facts;
        $found = [];
        foreach ([$lead->profile_url, $lead->bio_link, $site['instagram'] ?? null, $site['tiktok'] ?? null] as $url) {
            foreach (['instagram' => '~instagram\.com/([a-z0-9._]{1,30})/?(?:[?#]|$)~i', 'tiktok' => '~tiktok\.com/@([a-z0-9._]{2,24})/?(?:[?#]|$)~i'] as $source => $shape) {
                if (is_string($url) && preg_match($shape, $url, $m) && ! in_array(strtolower($m[1]), ['p', 'reel', 'explore', 'accounts'], true)) {
                    $found[$source] ??= strtolower($m[1]);
                }
            }
        }
        $own = ltrim(trim((string) $lead->source_handle), '@');
        if (in_array($lead->source, self::SOURCES, true) && preg_match('/^[a-z0-9._]{1,30}$/i', $own)) {
            $found[$lead->source] = strtolower($own);
        }

        return $found;
    }

    /** Leads somebody could still win, the best fit first. */
    private static function open()
    {
        return Lead::query()->whereIn('status', [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualified])->orderByDesc('fit_score')->orderBy('id');
    }

    /** @return array<int,string> lead id => handle, those whose numbers are missing or old */
    private function dueNumbers(string $source, int $most): array
    {
        $fresh = ShopPage::query()->where('source', $source)->where('read_at', '>', now()->subDays(self::AGAIN_DAYS))->pluck('lead_id')->flip();
        $due = [];
        foreach (self::open()->lazy(200) as $lead) {
            $handle = $fresh->has($lead->id) ? null : (self::handlesOf($lead)[$source] ?? null);
            if ($handle !== null && ! in_array($handle, $due, true)) {
                $due[$lead->id] = $handle;
            }
            if (count($due) >= $most) {
                break;
            }
        }

        return $due;
    }

    /** Pages with comments not read yet, the best scores first. */
    private function dueComments(string $source, int $most)
    {
        return ShopPage::query()->where('source', $source)->whereNotNull('read_at')->whereNotNull('last_posts')
            ->where(fn ($q) => $q->whereNull('comments_at')->orWhere('comments_at', '<', now()->subDays(self::AGAIN_DAYS)))
            ->whereHas('lead', fn ($q) => $q->whereIn('status', [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualified]))
            ->join('shop_scores', 'shop_scores.lead_id', '=', 'shop_pages.lead_id')->orderByDesc('shop_scores.score')->select('shop_pages.*')
            ->lazy(100)->filter(fn (ShopPage $p) => self::discussed($p) !== [])->take($most)->values()->collect();
    }

    /** The addresses of the posts people wrote most under. @return list<string> */
    private static function discussed(ShopPage $p): array
    {
        return collect($p->last_posts)->filter(fn ($x) => ($x['comments'] ?? 0) > 0)->sortByDesc('comments')->take(self::POSTS)->pluck('url')->values()->all();
    }

    public function waiting(): array
    {
        return collect(self::SOURCES)->mapWithKeys(fn ($s) => [$s => ['numbers' => count($this->dueNumbers($s, self::MOST_SHOPS)), 'comments' => $this->dueComments($s, self::MOST_SHOPS)->count()]])->all();
    }

    /** @throws RuntimeException with the sentence to show */
    public function start(string $kind, string $source, int $shops, ?int $by = null): ScrapeJob
    {
        $shops = max(1, min(self::MOST_SHOPS, $shops));
        if (ScrapeJob::query()->where('kind', $kind)->where('source', $source)->where('status', ScrapeJob::STATUS_RUNNING)->exists()) {
            throw new RuntimeException('This is being read already. Wait until it is done.');
        }
        if ($kind === 'numbers') {
            $due = $this->dueNumbers($source, $shops);
            $about = array_map(fn ($id, $handle) => ['lead' => $id, 'handle' => $handle], array_keys($due), $due);
            $go = fn (float $most) => $this->apify->startNumbers($source, array_values($due), self::TIKTOK_POSTS, $most);
            $results = count($due) * ($source === 'tiktok' ? self::TIKTOK_POSTS : 1);
        } else {
            $about = $this->dueComments($source, $shops)->map(fn (ShopPage $p) => ['page' => $p->id, 'handle' => $p->handle, 'urls' => self::discussed($p)])->all();
            $urls = array_merge(...array_column($about, 'urls') ?: [[]]);
            $go = fn (float $most) => $this->apify->startComments($source, $urls, self::COMMENTS, $most);
            $results = count($urls) * self::COMMENTS;
        }
        if ($about === []) {
            throw new RuntimeException($kind === 'numbers' ? 'No shop with a page there waits to be read.' : 'No shop has comments waiting. Read the numbers first.');
        }

        $row = ['kind' => $kind, 'source' => $source, 'keyword' => count($about) === 1 ? '1 shop' : count($about).' shops', 'count' => min(65535, $results), 'requested_by' => $by, 'about' => $about];
        if ($this->free($kind, $source)) {
            return ScrapeJob::create($row + ['job_id' => (string) Str::uuid(), 'run_id' => self::META, 'max_usd' => 0, 'spent_usd' => 0, 'status' => ScrapeJob::STATUS_RUNNING, 'started_at' => now()]);
        }

        return $this->paid->paid($row, self::most($kind, $source, count($about)), $go);
    }

    /** When it is switched on: each Monday after 10 in Nepal a few new shops, then their comments; each noon the best ones to Slack. */
    public function startDue(): void
    {
        $now = now('Asia/Kathmandu');
        // The channel in Settings has its own switch.
        if ($now->hour >= 12 && Cache::add('shops:slack:'.$now->toDateString(), true, now()->addDay())) {
            $this->tell();
        }
        if (! LeadSearchSetting::row()->shops_on || $now->hour < 10) {
            return;
        }
        foreach ($now->isMonday() ? ['numbers', 'comments'] : [] as $kind) {
            foreach (self::SOURCES as $source) {
                // The comments wait for that day's numbers.
                if ($kind === 'comments' && ($now->hour < 11 || ScrapeJob::query()->where('kind', 'numbers')->where('status', ScrapeJob::STATUS_RUNNING)->exists())) {
                    continue;
                }
                if (! Cache::add("shops:{$kind}:{$source}:".$now->toDateString(), true, now()->addDay())) {
                    continue;
                }
                try {
                    $this->start($kind, $source, self::WEEKLY);
                } catch (RuntimeException) {
                    // Nothing waits, or the month's limit is reached: next week again.
                }
            }
        }
    }

    /** Take in what finished. */
    public function follow(): void
    {
        foreach (ScrapeJob::query()->whereNotNull('kind')->where('status', ScrapeJob::STATUS_RUNNING)->get() as $job) {
            Cache::lock("shops:{$job->id}", 280)->get(fn () => $this->look($job->refresh()));
        }
    }

    private function look(ScrapeJob $job): void
    {
        if ($job->status !== ScrapeJob::STATUS_RUNNING) {
            return;
        }
        $old = $job->started_at->lt(now()->subHours(self::GIVE_UP_HOURS));
        if ($job->run_id === null) {
            if ($job->started_at->lt(now()->subMinutes(10))) {
                $this->end($job, null, 'It was cut off while starting. Its cost counts, and it is not tried again.');
            }

            return;
        }
        try {
            if ($job->run_id === self::META) {
                $this->askMeta($job);

                return;
            }
            $run = $this->apify->run($job->run_id);
            if (! $run['over']) {
                $old && $this->end($job, null, 'Apify did not finish.');

                return;
            }
            $items = $this->apify->items($run['dataset'], (int) $job->count);
            $read = $job->kind === 'numbers' ? $this->takeNumbers($job, $items) : $this->takeComments($job, $items);
            if ($job->kind === 'comments') {
                $this->apify->forget($run['dataset']);
            }
            $this->end($job, $run['usd'], $read === 0 ? ($run['well'] ? 'Apify found nothing on these pages.' : 'Apify stopped and found nothing.') : null, $read);
        } catch (\Throwable $e) {
            report($e);
            $old && $this->end($job, null, 'What Apify read could not be taken in.');
        }
    }

    private function end(ScrapeJob $job, ?float $usd, ?string $error, int $read = 0): void
    {
        $job->update(['status' => $error ? ScrapeJob::STATUS_FAILED : ScrapeJob::STATUS_DONE, 'finished_at' => now(), 'spent_usd' => $usd, 'error' => $error, 'created_leads' => $read]);
    }

    private function askMeta(ScrapeJob $job): void
    {
        $items = [];
        $why = null;
        foreach ((array) $job->about as $x) {
            try {
                $d = $this->meta->other($x['handle']);
            } catch (MetaRefused $e) {
                $why = $e->getMessage();
                break;
            }
            // In Apify's words, so that one reader takes both.
            $items[] = $d === null ? ['username' => $x['handle'], 'private' => true] : ['username' => $d['username'] ?? $x['handle'], 'followersCount' => $d['followers_count'] ?? null, 'postsCount' => $d['media_count'] ?? null,
                'latestPosts' => array_map(fn (array $m) => ['url' => $m['permalink'] ?? null, 'timestamp' => $m['timestamp'] ?? null, 'caption' => $m['caption'] ?? null, 'likesCount' => $m['like_count'] ?? null,
                    'commentsCount' => $m['comments_count'] ?? null, 'videoPlayCount' => $m['view_count'] ?? null], $d['media']['data'] ?? [])];
        }
        $asked = array_column($items, 'username');
        $job->about = array_values(array_filter((array) $job->about, fn ($x) => in_array($x['handle'], array_map('strtolower', $asked), true)));
        $read = $this->takeNumbers($job, $items);
        $this->end($job, 0, $why ?? ($read === 0 ? 'Meta knows none of these as business accounts.' : null), $read);
    }

    /** @param list<array<string,mixed>> $items @return int pages read */
    private function takeNumbers(ScrapeJob $job, array $items): int
    {
        $pages = $job->source === 'instagram' ? self::instagram($items) : self::tiktok($items);
        $read = 0;
        foreach ((array) $job->about as $x) {
            if (! Lead::query()->whereKey($x['lead'])->exists()) {
                continue;
            }
            $page = $pages[$x['handle']] ?? null;
            $row = ['handle' => $x['handle'], 'read_at' => now()];
            if ($page === null) {
                $row += ['trouble' => 'The page is private, closed or under another name.'];
            } else {
                $read++;
                $says = [];
                foreach ([...$page['captions'], Lead::query()->whereKey($x['lead'])->value('bio')] as $caption) {
                    $says = DeliveryTalk::add($says, DeliveryTalk::inCaption($caption));
                }
                $row += ['followers' => $page['followers'], 'posts' => $page['posts'], 'likes' => $page['likes'], 'last_posts' => $page['last'], 'says' => $says, 'trouble' => null]
                    + ShopMarks::summary($page['last'], $page['followers'], now()->getTimestamp());
            }
            ShopPage::query()->updateOrCreate(['lead_id' => $x['lead'], 'source' => $job->source], $row);
            $this->score((int) $x['lead']);
        }

        return $read;
    }

    /** @return array<string, array<string,mixed>> by handle */
    private static function instagram(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $handle = strtolower((string) ($i['username'] ?? ''));
            if ($handle === '' || ($i['private'] ?? false)) {
                continue;
            }
            $posts = collect($i['latestPosts'] ?? [])->filter(fn ($p) => is_array($p) && ! empty($p['url'] ?? $p['shortCode'] ?? null))->sortByDesc(fn ($p) => $p['timestamp'] ?? '')->values();
            $out[$handle] = ['followers' => self::number($i['followersCount'] ?? null), 'posts' => self::number($i['postsCount'] ?? null), 'likes' => null,
                'last' => $posts->map(fn ($p) => ['url' => (string) ($p['url'] ?? "https://www.instagram.com/p/{$p['shortCode']}/"), 'at' => self::day($p['timestamp'] ?? null), 'likes' => self::number($p['likesCount'] ?? null),
                    'comments' => self::number($p['commentsCount'] ?? null), 'views' => self::number($p['videoPlayCount'] ?? $p['videoViewCount'] ?? null)])->all(),
                'captions' => $posts->pluck('caption')->all()];
        }

        return $out;
    }

    /** One item a video, the shop's numbers on each. @return array<string, array<string,mixed>> by handle */
    private static function tiktok(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $by = (array) ($i['authorMeta'] ?? []);
            $handle = strtolower((string) ($by['name'] ?? ''));
            if ($handle === '') {
                continue;
            }
            $out[$handle] ??= ['followers' => self::number($by['fans'] ?? null), 'posts' => self::number($by['video'] ?? null), 'likes' => self::number($by['heart'] ?? null), 'last' => [], 'captions' => []];
            if (! empty($i['webVideoUrl'])) {
                $out[$handle]['last'][] = ['url' => (string) $i['webVideoUrl'], 'at' => self::day($i['createTimeISO'] ?? null), 'likes' => self::number($i['diggCount'] ?? null),
                    'comments' => self::number($i['commentCount'] ?? null), 'views' => self::number($i['playCount'] ?? null)];
                $out[$handle]['captions'][] = $i['text'] ?? null;
            }
        }
        foreach ($out as &$page) {
            usort($page['last'], fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
        }

        return $out;
    }

    /** @param list<array<string,mixed>> $items @return int comments read */
    private function takeComments(ScrapeJob $job, array $items): int
    {
        $of = [];
        foreach ((array) $job->about as $x) {
            foreach ($x['urls'] as $url) {
                $of[self::post($url)] = $x['page'];
            }
        }
        $handles = array_column((array) $job->about, 'handle', 'page');
        $sums = array_fill_keys(array_keys($handles), ['n' => 0, 'problems' => [], 'asks' => []]);
        foreach ($items as $i) {
            $page = null;
            foreach (['postUrl', 'videoWebUrl', 'inputUrl', 'commentUrl', 'url'] as $k) {
                $page ??= is_string($i[$k] ?? null) ? ($of[self::post($i[$k])] ?? null) : null;
            }
            // The shop's own answers are not its customers' words.
            $by = strtolower((string) ($i['ownerUsername'] ?? $i['uniqueId'] ?? ''));
            if ($page === null || ! is_string($i['text'] ?? null) || $by === $handles[$page]) {
                continue;
            }
            $talk = DeliveryTalk::of($i['text']);
            $sums[$page] = ['n' => $sums[$page]['n'] + 1, 'problems' => DeliveryTalk::add($sums[$page]['problems'], $talk['problems']), 'asks' => DeliveryTalk::add($sums[$page]['asks'], $talk['asks'])];
        }
        $all = array_sum(array_column($sums, 'n'));
        if ($all === 0) {
            return 0;
        }
        foreach ($sums as $id => $s) {
            if ($page = ShopPage::query()->find($id)) {
                $page->update(['problems' => $s['problems'], 'asks' => $s['asks'], 'comments_read' => $s['n'], 'comments_at' => now()]);
                $this->score($page->lead_id);
            }
        }

        return $all;
    }

    /** From its pages as they are now. Nothing is asked of Apify. */
    public function score(int $leadId): void
    {
        $lead = Lead::query()->find($leadId);
        $pages = ShopPage::query()->where('lead_id', $leadId)->whereNull('trouble')->get();
        if ($lead === null || $pages->isEmpty()) {
            return;
        }
        $marks = ShopMarks::of($lead->fit_score === null ? null : (int) $lead->fit_score, $pages->map(fn (ShopPage $p) => [
            'usual_views' => $p->usual_views, 'usual_likes' => $p->usual_likes, 'react' => $p->react, 'last_post_at' => $p->last_post_at?->format('Y-m-d H:i:s'),
            // What the shop says itself counts once a kind, however many captions repeat it.
            'problems' => DeliveryTalk::add((array) $p->problems, array_keys((array) $p->says)), 'asks' => (array) $p->asks, 'comments_read' => $p->comments_read,
        ])->all(), filled($lead->phone), now()->getTimestamp());
        ShopScore::query()->updateOrCreate(['lead_id' => $leadId], ['score' => $marks['score'], 'facts' => $marks['facts'], 'scored_at' => now()]);
    }

    /** The best shops the team hasn't heard of, in the Slack channel an admin chose. @return int how many, 0 when nothing went out */
    public function tell(): int
    {
        $best = ShopScore::query()->with(['lead:id,name,city,status', 'pages'])->where('score', '>=', ShopMarks::BEST)->whereNull('told_at')->whereNull('written_at')
            ->whereHas('lead', fn ($q) => $q->whereIn('status', [LeadStatus::New, LeadStatus::Contacted]))->orderByDesc('score')->limit(5)->get();
        if ($best->isEmpty() || ! $this->slack->bestShops($best)) {
            return 0;
        }
        ShopScore::query()->whereKey($best->modelKeys())->update(['told_at' => now()]);

        return $best->count();
    }

    /** One post's own code or number, whatever else its address carries. */
    private static function post(string $url): string
    {
        return preg_match('~/(?:p|reel|reels|tv)/([\w-]+)|/(?:video|photo)/(\d+)~', $url, $m) ? ($m[2] ?? $m[1]) : $url;
    }

    /** A hidden count comes as -1. */
    private static function number(mixed $v): ?int
    {
        return is_numeric($v) && $v >= 0 ? (int) $v : null;
    }

    private static function day(mixed $v): ?string
    {
        try {
            return is_string($v) && $v !== '' ? Carbon::parse($v)->utc()->format('Y-m-d\TH:i:s\Z') : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
