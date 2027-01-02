<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LeadStatus;
use App\Enums\UserRole;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadSearchSetting;
use App\Models\ScrapeJob;
use App\Models\ShopPage;
use App\Models\ShopScore;
use App\Models\SlackConfig;
use App\Models\User;
use App\Services\LeadSearches;
use App\Services\ShopReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Shops' numbers and comments through a stand-in Apify, Meta and Slack. All shops and people are made up. */
class ShopScoresTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'apify_api_made_up_1234';

    private array $started = [];

    private array $deleted = [];

    private array $slack = [];

    private mixed $meta = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.apify.token' => '', 'services.instagram.user_id' => '', 'services.instagram.access_token' => '']);
        $this->travelTo('2027-01-04 06:00:00'); // a Monday, 11:45 in Nepal
        Http::preventStrayRequests();
        Http::fake(function (Sent $r) {
            $url = $r->url();
            if (str_contains($url, 'hooks.slack.test')) {
                $this->slack[] = $r->data();

                return Http::response('ok');
            }
            if (str_contains($url, 'graph.facebook.com')) {
                return $this->meta;
            }
            if (preg_match('~/acts/([^/]+)/runs~', $url, $m)) {
                $this->started[] = [$m[1], $r->data(), $url];

                return Http::response(['data' => ['id' => $m[1]]], 201);
            }
            if (preg_match('~/actor-runs/([^/?]+)~', $url, $m)) {
                return Http::response(['data' => ['status' => 'SUCCEEDED', 'usageTotalUsd' => 0.02, 'defaultDatasetId' => rawurldecode($m[1])]]);
            }
            if (preg_match('~/datasets/([^/?]+)~', $url, $m)) {
                if ($r->method() === 'DELETE') {
                    $this->deleted[] = rawurldecode($m[1]);

                    return Http::response('', 204);
                }

                return Http::response($this->found(rawurldecode($m[1])));
            }

            return Http::response([], 500);
        });
    }

    private function found(string $actor): array
    {
        $comment = fn (string $text, string $by = 'asha.sample') => ['text' => $text, 'ownerUsername' => $by, 'postUrl' => 'https://www.instagram.com/reel/AAA111/?x=1', 'ownerProfilePicUrl' => 'https://p.example/a.jpg'];

        return match ($actor) {
            'apify~instagram-scraper' => [['username' => 'Paper.Lantern', 'followersCount' => 12000, 'postsCount' => 210, 'latestPosts' => [
                ['url' => 'https://www.instagram.com/reel/AAA111/', 'timestamp' => '2027-01-03T05:00:00.000Z', 'likesCount' => 420, 'commentsCount' => 31, 'videoPlayCount' => 9000, 'caption' => 'Delivery inside valley 2-3 days'],
                ['shortCode' => 'BBB222', 'timestamp' => '2026-12-20T05:00:00.000Z', 'likesCount' => -1, 'commentsCount' => 0, 'videoPlayCount' => 7000, 'caption' => 'New lanterns'],
            ]]],
            'clockworks~tiktok-profile-scraper' => array_map(fn ($n) => ['authorMeta' => ['name' => 'mintleaf', 'fans' => 800, 'heart' => 9000, 'video' => 40], 'webVideoUrl' => "https://www.tiktok.com/@mintleaf/video/700{$n}", 'createTimeISO' => "2026-08-0{$n}T05:00:00.000Z",
                'playCount' => 300, 'diggCount' => 9, 'commentCount' => 2, 'text' => 'mint'], [1, 2]),
            'apify~instagram-comment-scraper' => [$comment('parcel ajhai aayena'), $comment('Order gareko 2 hapta bhayo'), $comment('reply nai gardainau'), $comment('so pretty'), $comment('Pokhara ma delivery huncha?'), $comment('parcel dhilo bhayo sorry hai', 'Paper.Lantern'),
                ['text' => 'parcel ajhai aayena', 'ownerUsername' => 'x', 'postUrl' => 'https://www.instagram.com/p/OTHER9/']],
            default => [],
        };
    }

    private function as(UserRole $role): User
    {
        $this->actingAs($u = User::create(['name' => "Sample {$role->value}", 'email' => $role->value.'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]), 'sanctum');

        return $u;
    }

    private function ready(float $limit = 5): void
    {
        LeadSearchSetting::row()->update(['apify_key' => self::KEY, 'month_limit_usd' => $limit]);
    }

    private function shop(array $more = []): Lead
    {
        return Lead::withoutEvents(fn () => tap(new Lead($more + ['name' => 'Paper Lantern', 'phone' => '9800000041', 'source' => 'instagram', 'source_handle' => 'paper.lantern', 'status' => LeadStatus::New]), fn ($l) => $l->forceFill(['fit_score' => 85])->save()));
    }

    public function test_numbers_then_comments_make_a_score_and_no_commenter_is_kept(): void
    {
        $lead = $this->shop();
        $this->ready();
        $this->as(UserRole::Admin);

        $this->postJson('/api/shop-scores/read', ['kind' => 'numbers', 'source' => 'instagram', 'shops' => 10])->assertStatus(202)->assertJsonPath('runs.0.status', 'running');
        $this->assertSame(['https://www.instagram.com/paper.lantern/'], $this->started[0][1]['directUrls']);
        $this->assertStringContainsString('maxTotalChargeUsd=0.02', $this->started[0][2]);
        $this->artisan('crm:read-shops');

        $page = ShopPage::firstOrFail();
        $this->assertSame([12000, 8000, 420, ['slow' => 1], null], [$page->followers, $page->usual_views, $page->usual_likes, $page->says, $page->comments_read]);
        $before = ShopScore::firstOrFail()->score;

        $this->postJson('/api/shop-scores/read', ['kind' => 'comments', 'source' => 'instagram', 'shops' => 10])->assertStatus(202);
        // Only the post somebody wrote under.
        $this->assertSame(['https://www.instagram.com/reel/AAA111/'], $this->started[1][1]['directUrls']);
        $this->artisan('crm:read-shops');

        $page->refresh();
        // Not the shop's own answer, and not a comment from elsewhere.
        $this->assertSame([5, ['late' => 2, 'silent' => 1], ['where_to' => 1]], [$page->comments_read, $page->problems, $page->asks]);
        $this->assertSame(['apify~instagram-comment-scraper'], $this->deleted);
        $this->assertGreaterThan($before, ShopScore::firstOrFail()->score);
        foreach (['shop_pages', 'shop_scores', 'scrape_jobs'] as $table) {
            $this->assertDoesNotMatchRegularExpression('/asha\.sample|ajhai|hapta|p\.example/', (string) json_encode(DB::table($table)->get()), $table);
        }

        $r = $this->getJson('/api/shop-scores')->assertOk()->assertJsonPath('data.0.id', $lead->id)->assertJsonPath('data.0.band', 'best')->assertJsonPath('data.0.message.mobile', '9800000041')->assertJsonPath('talk.problems.late.mentions', 2);
        $this->assertStringContainsString('Tapai ko Instagram herdai thiye. Comment ma customer haru parcel', $r->json('data.0.message.ne'));
        $this->assertSame(1, $this->getJson('/api/shop-scores?about=late')->json('total'));
        $this->assertSame(0, $this->getJson('/api/shop-scores?about=damage')->json('total'));
        // Leads' own searches don't list these runs, and both count in one limit.
        $this->assertSame([], $this->getJson('/api/lead-searches')->json('runs'));
        $this->assertSame(0.04, LeadSearches::spent());
    }

    public function test_it_stays_inside_the_limit_and_reads_nobody_twice(): void
    {
        $this->shop();
        $this->as(UserRole::Admin);
        $ask = fn () => $this->postJson('/api/shop-scores/read', ['kind' => 'numbers', 'source' => 'instagram', 'shops' => 5]);
        $ask()->assertStatus(422);
        $this->ready(0.01);
        $ask()->assertStatus(422);
        $this->assertSame([], $this->started);
        $this->ready();
        $ask()->assertStatus(202);
        $ask()->assertStatus(422)->assertJsonPath('message', 'This is being read already. Wait until it is done.');
        $this->artisan('crm:read-shops');
        $ask()->assertStatus(422)->assertJsonPath('message', 'No shop with a page there waits to be read.');
        $this->assertCount(1, $this->started);
    }

    public function test_a_silent_tiktok_shop_scores_low_and_a_page_that_is_gone_says_so(): void
    {
        $silent = $this->shop(['name' => 'Mint Leaf', 'source' => 'tiktok', 'source_handle' => '@mintleaf', 'phone' => '9800000021']);
        $gone = $this->shop(['name' => 'Gone', 'source' => 'maps', 'source_handle' => 'x', 'profile_url' => 'https://www.tiktok.com/@gone.shop', 'phone' => '9800000022']);
        $this->ready();
        app(ShopReader::class)->start('numbers', 'tiktok', 5);
        app(ShopReader::class)->follow();
        $s = ShopScore::firstOrFail();
        $this->assertSame([$silent->id, true], [$s->lead_id, $s->facts['silent']]);
        $this->assertLessThanOrEqual(40, $s->score);
        $this->assertNotNull(ShopPage::where('lead_id', $gone->id)->value('trouble'));
    }

    public function test_metas_own_way_is_free_and_comes_first(): void
    {
        config(['services.instagram.user_id' => '17840000000000000', 'services.instagram.access_token' => 'made-up']);
        $this->meta = Http::response(['business_discovery' => ['username' => 'paper.lantern', 'followers_count' => 5000, 'media_count' => 90, 'media' => ['data' => [
            ['permalink' => 'https://www.instagram.com/reel/AAA111/', 'timestamp' => '2027-01-02T05:00:00+0000', 'like_count' => 100, 'comments_count' => 8, 'view_count' => 2500]]]]]);
        $this->shop();
        app(ShopReader::class)->start('numbers', 'instagram', 5);
        app(ShopReader::class)->follow();
        $this->assertSame([5000, 2500], [ShopPage::first()->followers, ShopPage::first()->usual_views]);
        $this->assertSame([], $this->started);
        $this->assertSame(0.0, LeadSearches::spent());
    }

    public function test_a_refused_token_marks_no_shop_as_gone(): void
    {
        config(['services.instagram.user_id' => '17840000000000000', 'services.instagram.access_token' => 'made-up']);
        $this->meta = Http::response(['error' => ['code' => 190, 'message' => 'expired']], 400);
        $this->shop();
        app(ShopReader::class)->start('numbers', 'instagram', 5);
        app(ShopReader::class)->follow();
        $this->assertSame(0, ShopPage::count());
        $this->assertStringContainsString('Meta refused', (string) ScrapeJob::first()->error);
    }

    public function test_a_person_says_it_was_sent_and_no_automation_starts(): void
    {
        $lead = $this->shop();
        ShopPage::create(['lead_id' => $lead->id, 'source' => 'instagram', 'handle' => 'paper.lantern', 'read_at' => now(), 'usual_views' => 100, 'last_post_at' => now()]);
        app(ShopReader::class)->score($lead->id);
        $told = 0;
        Lead::updated(function () use (&$told) {
            $told++;
        });
        $this->as(UserRole::SalesMarketing);
        $this->postJson("/api/shop-scores/{$lead->id}/written", ['written' => true])->assertOk()->assertJsonPath('written_by', 'Sample sales_marketing')->assertJsonPath('status', 'contacted');
        $this->assertSame([0, 1], [$told, LeadActivity::where('lead_id', $lead->id)->count()]);
        $this->assertSame([1, 0], [$this->getJson('/api/shop-scores')->json('counts.written'), $this->getJson('/api/shop-scores')->json('counts.best')]);
        $this->patchJson('/api/admin/shop-scores', ['on' => true])->assertForbidden();
        $this->postJson('/api/admin/shop-scores/tell')->assertForbidden();
    }

    public function test_slack_hears_of_each_best_shop_once_without_its_number_and_only_when_a_channel_is_chosen(): void
    {
        $lead = $this->shop(['name' => 'Paper <!channel> *Lantern*']);
        ShopScore::create(['lead_id' => $lead->id, 'score' => 88, 'facts' => ['points' => [], 'problems' => ['late' => 3], 'asks' => [], 'comments_read' => 40, 'days_since_post' => 1], 'scored_at' => now()]);
        $this->as(UserRole::Admin);
        $this->assertFalse((bool) SlackConfig::find('shops')->enabled);
        $this->postJson('/api/admin/shop-scores/tell')->assertStatus(422);
        $this->assertSame(0, app(ShopReader::class)->tell());

        // With no address of its own it goes to the marketing and sales channel.
        SlackConfig::updateOrCreate(['channel' => 'marketing'], ['enabled' => true, 'webhook_url' => 'https://hooks.slack.test/sales', 'events' => []]);
        SlackConfig::find('shops')->update(['enabled' => true]);
        $this->assertSame('https://hooks.slack.test/sales', SlackConfig::find('shops')->address());
        $this->travel(1)->hours();
        $this->artisan('crm:read-shops');
        $this->artisan('crm:read-shops');
        $this->assertCount(1, $this->slack);
        $sent = json_encode($this->slack[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString("/admin/leads/{$lead->id}", $sent);
        $this->assertStringContainsString('Parcel late or never came: 3 mentions', $sent);
        $this->assertStringNotContainsString('<!channel>', $sent);
        $this->assertStringNotContainsString('9800000041', $sent);
    }

    public function test_by_itself_it_reads_a_few_shops_on_mondays_once_switched_on(): void
    {
        $this->shop();
        $this->artisan('crm:read-shops');
        $this->assertSame([], $this->started);
        $this->as(UserRole::Admin);
        $this->patchJson('/api/admin/shop-scores', ['on' => true])->assertStatus(422);
        $this->ready();
        $this->patchJson('/api/admin/shop-scores', ['on' => true])->assertOk()->assertJsonPath('on', true);
        foreach ([1, 2, 3] as $_) {
            $this->artisan('crm:read-shops');
        }
        $this->assertSame(['apify~instagram-scraper', 'apify~instagram-comment-scraper'], array_column($this->started, 0));
        $this->travel(1)->days();
        $this->artisan('crm:read-shops');
        $this->assertCount(2, $this->started);
    }
}
