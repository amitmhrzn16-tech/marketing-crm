<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Lead;
use App\Models\LeadSearch;
use App\Models\LeadSearchSetting;
use App\Models\ScrapeJob;
use App\Models\User;
use App\Services\LeadSearches;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Searches through a stand-in Apify. Shops and the key are made up. */
class LeadSearchTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'apify_api_made_up_1234';

    private string $status = 'SUCCEEDED';

    private int $starts = 0;

    private mixed $startSays = 201;

    private array $finds = [
        ['title' => 'Paper Lantern Gifts', 'phone' => '+977 980-0000041', 'placeId' => 'p1', 'url' => 'https://maps.example/p1', 'city' => 'Kathmandu'],
        ['title' => 'Mint Leaf', 'phone' => '+977 980-0000021', 'placeId' => 'p2', 'url' => 'https://maps.example/p2'],
        ['title' => 'Shut For Good', 'phone' => '+977 980-0000042', 'permanentlyClosed' => true],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.apify.token' => '']);
        $this->travelTo('2026-12-26 06:00:00');
        Http::fake(function (Sent $r) {
            $this->assertStringNotContainsString(self::KEY, $r->url());
            if (! $r->hasHeader('Authorization', 'Bearer '.self::KEY)) {
                return Http::response(['error' => ['type' => 'user-or-token-not-found']], 401);
            }

            return match (true) {
                str_contains($r->url(), '/users/me/limits') => Http::response(['data' => ['current' => ['monthlyUsageUsd' => 0.4]]]),
                str_contains($r->url(), '/users/me') => Http::response(['data' => ['plan' => ['id' => 'FREE', 'monthlyUsageCreditsUsd' => 5]]]),
                str_contains($r->url(), '/runs') && $r->method() === 'POST' => $this->started(),
                str_contains($r->url(), '/actor-runs/') => Http::response(['data' => ['status' => $this->status, 'usageTotalUsd' => 0.037, 'defaultDatasetId' => 'd1']]),
                str_contains($r->url(), '/datasets/d1/items') => Http::response($this->finds),
                default => Http::response([], 500),
            };
        });
    }

    private function started(): mixed
    {
        $this->starts++;
        if ($this->startSays === 'lost') {
            throw new ConnectionException('timed out for https://api.apify.com');
        }

        return Http::response(['data' => ['id' => 'run1']], $this->startSays);
    }

    private function as(UserRole $role): User
    {
        $this->actingAs($u = User::create(['name' => $role->value, 'email' => $role->value.'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]), 'sanctum');

        return $u;
    }

    private function ready(float $limit = 5): void
    {
        LeadSearchSetting::row()->update(['apify_key' => self::KEY, 'month_limit_usd' => $limit]);
    }

    public function test_the_key_is_tried_kept_locked_and_never_shown(): void
    {
        $this->as(UserRole::Admin);
        $this->putJson('/api/admin/lead-search/key', ['key' => 'wrong'])->assertStatus(422);
        $this->assertSame('', LeadSearchSetting::key());

        $r = $this->putJson('/api/admin/lead-search/key', ['key' => ' '.self::KEY.' '])->assertOk()->assertJsonPath('key_set', true)->assertJsonPath('account.included_usd', 5);
        $this->assertStringNotContainsString('made_up', $r->getContent());
        $this->assertStringNotContainsString('made_up', (string) DB::table('lead_search_settings')->value('apify_key'));
        $this->assertStringNotContainsString('made_up', $this->getJson('/api/lead-searches')->getContent());

        $this->deleteJson('/api/admin/lead-search/key')->assertJsonPath('key_set', false);
    }

    public function test_only_an_admin_sets_it_up_and_it_stays_off_until_all_is_set(): void
    {
        $this->as(UserRole::SalesMarketing);
        $this->patchJson('/api/admin/lead-search', ['on' => true])->assertForbidden();
        $this->postJson('/api/admin/lead-searches', [])->assertForbidden();

        $this->as(UserRole::Admin);
        $this->patchJson('/api/admin/lead-search', ['on' => true])->assertStatus(422);
        $this->ready();
        $this->patchJson('/api/admin/lead-search', ['on' => true])->assertStatus(422)->assertJsonPath('message', 'Add a search first, with how often it runs.');
        $this->postJson('/api/admin/lead-searches', ['source' => 'linkedin', 'keyword' => 'a', 'location' => 'b', 'count' => 5, 'every' => 'week'])->assertStatus(422);
        $this->postJson('/api/admin/lead-searches', ['source' => 'maps', 'keyword' => 'clothing store', 'location' => 'Lalitpur, Nepal', 'count' => 20, 'every' => 'week'])->assertOk()->assertJsonPath('searches.0.most_usd', 0.12);
        $this->travel(30)->days();
        $this->artisan('crm:search-leads');
        $this->assertSame(0, $this->starts);
        // What was missed while it was off doesn't all run at once.
        $this->patchJson('/api/admin/lead-search', ['on' => true])->assertOk();
        $this->artisan('crm:search-leads');
        $this->assertSame(0, $this->starts);
        $this->travel(8)->days();
        $this->artisan('crm:search-leads');
        $this->artisan('crm:search-leads');
        $this->assertSame(1, $this->starts);
    }

    public function test_what_is_found_becomes_leads_once_without_vendors_and_starts_no_message(): void
    {
        Client::withoutEvents(fn () => tap(new Client(['name' => 'Mint Leaf', 'mobile' => '9800000021', 'email' => 'm@example.test', 'status' => 'Added', 'onboarding_date' => now()]), fn ($c) => $c->forceFill(['phone_normalized' => '9800000021'])->save()));
        // An automation starts from this event, and could send a message.
        $told = 0;
        Lead::created(function () use (&$told) {
            $told++;
        });
        $this->ready();
        $this->as(UserRole::Admin);
        foreach ([1, 2] as $_) {
            $this->postJson('/api/scrape', ['source' => 'maps', 'keyword' => 'gift shop', 'location' => 'Kathmandu, Nepal'])->assertStatus(202);
            $this->artisan('crm:search-leads');
        }
        $this->assertSame(['9800000041'], Lead::pluck('phone')->all());
        [$a, $b] = ScrapeJob::orderBy('id')->get()->all();
        $this->assertSame([1, 1, 0, 2], [$a->created_leads, $a->duplicate_leads, $b->created_leads, $b->duplicate_leads]);
        $this->assertSame(0, $told);
        $this->assertEqualsWithDelta(0.074, LeadSearches::spent(), 0.0001);
        Http::assertSent(fn (Sent $r) => str_contains($r->url(), 'maxTotalChargeUsd=0.12') && str_contains($r->url(), 'compass~crawler-google-places/runs'));
    }

    public function test_the_months_limit_holds_and_starts_again_next_month(): void
    {
        $this->ready(0.2);
        $this->status = 'RUNNING';
        $s = app(LeadSearches::class);
        $s->start('maps', 'a', 'Kathmandu', 20);
        $this->as(UserRole::Admin);
        $this->postJson('/api/scrape', ['source' => 'maps', 'keyword' => 'b', 'count' => 20])->assertStatus(422)->assertJsonPath('message', 'This search could cost $0.12, and only $0.08 of the month\'s $0.20 is left.');
        $this->assertSame(1, $this->starts);
        $this->travelTo('2026-12-31 18:20:00'); // the 1st in Nepal
        $this->postJson('/api/scrape', ['source' => 'maps', 'keyword' => 'b', 'count' => 20])->assertStatus(202);

        // The schedule says why it didn't run, and tries at its next time.
        LeadSearchSetting::row()->update(['on' => true]);
        LeadSearch::create(['source' => 'maps', 'keyword' => 'c', 'location' => 'Pokhara', 'count' => 20, 'every' => 'day', 'next_at' => now()]);
        $this->artisan('crm:search-leads');
        $this->assertSame(2, $this->starts);
        $this->assertStringContainsString('left', (string) ScrapeJob::latest('id')->first()->error);
        $this->assertTrue(LeadSearch::first()->next_at->isFuture());
    }

    public function test_a_lost_answer_counts_and_is_not_tried_again_and_a_no_costs_nothing(): void
    {
        $this->ready();
        $this->startSays = 'lost';
        $job = app(LeadSearches::class)->start('maps', 'a', null, 20);
        $this->assertSame('failed', $job->status);
        $this->assertStringNotContainsString('http', $job->error);
        $this->artisan('crm:search-leads');
        $this->assertSame(1, $this->starts);
        $this->assertSame(0.12, LeadSearches::spent());

        $this->startSays = 402;
        $this->assertStringContainsString('used up', app(LeadSearches::class)->start('maps', 'a', null, 20)->error);
        $this->assertSame(0.12, LeadSearches::spent());
    }

    public function test_private_people_on_instagram_are_left_out(): void
    {
        $this->ready();
        $this->finds = [
            ['username' => 'lantern.shop', 'fullName' => 'Lantern Shop', 'isBusinessAccount' => true, 'biography' => 'Call 980-0000051'],
            ['username' => 'somebody', 'fullName' => 'Somebody', 'isBusinessAccount' => false],
            ['username' => 'closed.one', 'isBusinessAccount' => true, 'private' => true],
        ];
        app(LeadSearches::class)->start('instagram', 'gift shop', 'Kathmandu', 10);
        $this->artisan('crm:search-leads');
        $this->assertSame(['lantern.shop'], Lead::pluck('source_handle')->all());
    }
}
