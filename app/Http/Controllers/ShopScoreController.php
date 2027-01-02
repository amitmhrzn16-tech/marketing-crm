<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadSearchSetting;
use App\Models\ScrapeJob;
use App\Models\ShopPage;
use App\Models\ShopScore;
use App\Models\SlackConfig;
use App\Services\LeadSearches;
use App\Services\ShopReader;
use App\Support\DeliveryTalk;
use App\Support\ShopMarks;
use App\Support\ShopMessage;
use App\Support\PhoneNormalizer;
use App\Support\ShopWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Leads > Shop scores: which shops to write to first, why, and the message for each. A person sends it. */
class ShopScoreController extends Controller
{
    private const PER_PAGE = 25;

    /** GET /shop-scores?show=&about=&q=&page= */
    public function index(Request $request, ShopReader $reader): JsonResponse
    {
        $v = $request->validate(['show' => ['nullable', Rule::in(['best', 'good', 'later', 'written'])], 'about' => ['nullable', Rule::in(array_keys(DeliveryTalk::PROBLEMS + DeliveryTalk::ASKS))], 'q' => 'nullable|string|max:120', 'page' => 'nullable|integer|min:1']);
        $open = fn () => ShopScore::query()->whereHas('lead', fn (Builder $q) => $q->whereNotIn('status', [LeadStatus::Converted, LeadStatus::Lost, LeadStatus::Dormant]));
        $band = fn (Builder $q, ?string $show) => match ($show) {
            'best' => $q->whereNull('written_at')->where('score', '>=', ShopMarks::BEST),
            'good' => $q->whereNull('written_at')->whereBetween('score', [ShopMarks::GOOD, ShopMarks::BEST - 1]),
            'later' => $q->whereNull('written_at')->where('score', '<', ShopMarks::GOOD),
            'written' => $q->whereNotNull('written_at'),
            default => $q,
        };
        $list = $band($open(), $v['show'] ?? null)
            ->when($v['about'] ?? null, fn (Builder $q, $k) => $q->where(fn ($w) => $w->whereNotNull("facts->problems->{$k}")->orWhereNotNull("facts->asks->{$k}")))
            ->when($v['q'] ?? null, fn (Builder $q, $t) => $q->whereHas('lead', fn ($l) => $l->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($t, '%_\\').'%')->orWhere('phone', 'like', '%'.addcslashes($t, '%_\\').'%'))))
            ->with(['lead', 'pages', 'writer:id,name'])->orderByDesc('score')->orderBy('lead_id')->paginate(self::PER_PAGE);

        return response()->json([
            'counts' => collect(['', 'best', 'good', 'later', 'written'])->mapWithKeys(fn ($b) => [$b => $band($open(), $b ?: null)->count()]),
            'talk' => $this->talk($open()),
            'words' => ['problems' => DeliveryTalk::PROBLEMS, 'asks' => DeliveryTalk::ASKS],
            'data' => $list->getCollection()->map(fn (ShopScore $s) => $this->shop($s)),
            'page' => $list->currentPage(), 'last_page' => $list->lastPage(), 'total' => $list->total(),
            'reading' => $this->reading($request, $reader),
        ]);
    }

    /** POST /shop-scores/read: numbers or comments of the next shops. Costs money at Apify, inside the limit. */
    public function read(Request $request, ShopReader $reader): JsonResponse
    {
        abort_unless($request->user()->hasPermission('dispatch_scraper'), 403, 'You do not have permission to read shops.');
        $v = $request->validate(['kind' => ['required', Rule::in(['numbers', 'comments'])], 'source' => ['required', Rule::in(ShopReader::SOURCES)], 'shops' => 'required|integer|min:1|max:'.ShopReader::MOST_SHOPS]);
        try {
            $job = $reader->start($v['kind'], $v['source'], (int) $v['shops'], $request->user()->id);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        abort_if($job->status === ScrapeJob::STATUS_FAILED, 422, (string) $job->error);

        return response()->json($this->reading($request, $reader), 202);
    }

    /** POST /shop-scores/{lead}/written: a person says that they sent it. Marketing itself sends nothing. */
    public function written(Request $request, Lead $lead): JsonResponse
    {
        $score = ShopScore::query()->where('lead_id', $lead->id)->firstOrFail();
        $on = $request->validate(['written' => 'required|boolean'])['written'];
        if ($on && $score->written_at === null) {
            $score->update(['written_at' => now(), 'written_by' => $request->user()->id]);
            // No events: an automation set for "contacted" must not send a second message.
            if ($lead->status === LeadStatus::New) {
                Lead::withoutEvents(fn () => $lead->update(['status' => LeadStatus::Contacted]));
                LeadActivity::create(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'type' => 'status_changed', 'field' => 'status', 'from_value' => 'new', 'to_value' => 'contacted: wrote to the shop', 'created_at' => now()]);
            }
        } elseif (! $on) {
            $score->update(['written_at' => null, 'written_by' => null]);
        }

        return response()->json($this->shop($score->fresh(['lead', 'pages', 'writer'])));
    }

    /** PATCH /admin/shop-scores: reading a few shops each week by itself */
    public function settings(Request $request, ShopReader $reader): JsonResponse
    {
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        if ($on) {
            abort_if(LeadSearchSetting::key() === '', 422, "Enter Apify's key on Lead search first.");
            abort_if(LeadSearchSetting::row()->month_limit_usd === null, 422, 'Set the most to spend in a month on Lead search first.');
        }
        LeadSearchSetting::row()->update(['shops_on' => $on]);

        return response()->json($this->reading($request, $reader));
    }

    /** POST /admin/shop-scores/tell: the best ones nobody was told of, to Slack now */
    public function tell(ShopReader $reader): JsonResponse
    {
        abort_unless(self::slackReady(), 422, 'Switch it on first in Settings, under Slack.');

        return response()->json(['told' => $reader->tell()]);
    }

    private static function slackReady(): bool
    {
        $c = SlackConfig::find('shops');

        return $c !== null && $c->enabled && filled($c->address());
    }

    private function shop(ShopScore $s): array
    {
        $f = $s->facts;
        $site = $s->pages->sortByDesc(fn (ShopPage $p) => (array_sum((array) $p->problems) + count((array) $p->says)) * 100 + array_sum((array) $p->asks))->first();
        $m = ShopMessage::for($s->lead->name, $f['problems'] ?? [], $f['asks'] ?? [], $site?->source);

        return [
            'id' => $s->lead_id, 'name' => $s->lead->name, 'city' => $s->lead->city, 'phone' => $s->lead->phone, 'status' => $s->lead->status->value,
            'score' => $s->score, 'band' => ShopMarks::band($s->score), 'why' => ShopWords::why($f), 'facts' => $f,
            'pages' => $s->pages->map(fn (ShopPage $p) => $p->only(['source', 'handle', 'followers', 'posts', 'likes', 'usual_views', 'usual_likes', 'usual_comments', 'react', 'posts_30', 'last_post_at', 'comments_read', 'says', 'trouble', 'read_at']) + ['url' => $p->url()])->values(),
            'message' => $m + ['mobile' => PhoneNormalizer::canonical($s->lead->phone)],
            'told_at' => $s->told_at, 'written_at' => $s->written_at, 'written_by' => $s->writer?->name,
        ];
    }

    /** What customers say about delivery over all open shops: mentions, and in how many shops. */
    private function talk(Builder $open): array
    {
        $sum = ['problems' => [], 'asks' => []];
        $comments = $with = $shops = 0;
        foreach ($open->lazyById(300) as $s) {
            $shops++;
            $comments += (int) ($s->facts['comments_read'] ?? 0);
            $with += (int) (($s->facts['problems'] ?? []) !== []);
            foreach (array_keys($sum) as $what) {
                foreach ($s->facts[$what] ?? [] as $k => $n) {
                    $sum[$what][$k] = ['mentions' => ($sum[$what][$k]['mentions'] ?? 0) + $n, 'shops' => ($sum[$what][$k]['shops'] ?? 0) + 1];
                }
            }
        }
        foreach ($sum as &$kinds) {
            uasort($kinds, fn ($a, $b) => $b['mentions'] <=> $a['mentions']);
        }

        return $sum + ['comments_read' => $comments, 'shops_with_problems' => $with, 'shops' => $shops];
    }

    private function reading(Request $request, ShopReader $reader): array
    {
        $s = LeadSearchSetting::row();

        return [
            'key_set' => LeadSearchSetting::key() !== '', 'month_limit_usd' => $s->month_limit_usd, 'spent_usd' => LeadSearches::spent(), 'on' => (bool) $s->shops_on,
            'waiting' => $reader->waiting(),
            'free' => ['instagram' => $reader->free('numbers', 'instagram')],
            'most_usd' => collect(['numbers', 'comments'])->mapWithKeys(fn ($k) => [$k => collect(ShopReader::SOURCES)->mapWithKeys(fn ($x) => [$x => collect([5, 10, 20, 50])->mapWithKeys(fn ($n) => [$n => $reader->free($k, $x) ? 0 : ShopReader::most($k, $x, $n)])])]),
            'weekly' => ShopReader::WEEKLY,
            'runs' => ScrapeJob::query()->whereNotNull('kind')->latest('id')->limit(6)->get(['job_id', 'kind', 'source', 'keyword', 'status', 'error', 'created_leads', 'spent_usd', 'max_usd', 'created_at']),
            'may_read' => $request->user()->hasPermission('dispatch_scraper'), 'slack' => self::slackReady(),
        ];
    }
}
