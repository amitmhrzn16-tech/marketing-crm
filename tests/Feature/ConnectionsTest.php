<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LeadStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Lead;
use App\Models\Link;
use App\Models\SupportNotice;
use App\Models\User;
use App\Models\VendorProblem;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/** Setup on Connections, news for support, parcel search and Meta ads, against stand-ins. Every key, shop and number is made up. */
class ConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $sales;

    private int $supportSays = 200;

    private array $changed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 12:00:00');
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->sales = User::factory()->create(['role' => UserRole::SalesMarketing]);
        Http::preventStrayRequests();
        Http::fake(function (Sent $r) {
            $this->assertStringNotContainsString('made-up', $r->url());
            $u = $r->url();

            return match (true) {
                str_starts_with($u, 'https://support.example/api/webhooks/marketing') => Http::response([], $r->hasHeader('Authorization', 'Bearer made-up-support') ? $this->supportSays : 401),
                str_starts_with($u, 'https://api.brevo.com') => Http::response([], $r->hasHeader('api-key', 'made-up-brevo') ? 200 : 401),
                str_contains($u, '/api/v1/track/phone') => $r['phone'] === '9800000001'
                    ? Http::response(['read_at' => '2026-12-26T11:00:00Z', 'parcels' => [['shop' => 'Paper Lantern', 'step' => 'out', 'since' => '2026-12-26', 'cod' => '999', 'customer' => 'Somebody', 'journey' => [['step' => 'booked', 'at' => '2026-12-25T10:00', 'rider' => 'x']]]]])
                    : Http::response(['parcels' => []]),
                str_starts_with($u, 'https://graph.facebook.com/v26.0/') => $this->meta($r),
                default => Http::response([], 500),
            };
        });
    }

    private function meta(Sent $r)
    {
        if (! $r->hasHeader('Authorization', 'Bearer made-up-meta')) {
            return Http::response(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 401);
        }
        if ($r->method() === 'POST') {
            $this->changed[] = [basename(parse_url($r->url(), PHP_URL_PATH)) => $r->data()];

            return Http::response(['success' => true]);
        }
        $path = parse_url($r->url(), PHP_URL_PATH);

        return Http::response(match (true) {
            str_ends_with($path, '/act_1234567') => ['name' => 'Packrs test account', 'currency' => 'USD', 'account_status' => 1],
            str_ends_with($path, '/campaigns') => ['data' => [
                ['id' => '10001', 'name' => 'New shops', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'objective' => 'OUTCOME_LEADS', 'daily_budget' => '500'],
                ['id' => '10002', 'name' => 'Old one', 'status' => 'PAUSED', 'effective_status' => 'PAUSED', 'objective' => 'OUTCOME_ENGAGEMENT'],
                ['id' => '10003', 'name' => 'In all', 'status' => 'PAUSED', 'effective_status' => 'PAUSED', 'objective' => 'OUTCOME_TRAFFIC', 'lifetime_budget' => '9000'],
            ]],
            str_ends_with($path, '/adsets') => ['data' => [
                ['id' => '20001', 'name' => 'Kathmandu', 'campaign_id' => '10002', 'status' => 'ACTIVE', 'effective_status' => 'CAMPAIGN_PAUSED', 'daily_budget' => '700'],
                ['id' => '20002', 'name' => 'Pokhara', 'campaign_id' => '10002', 'status' => 'ACTIVE', 'effective_status' => 'CAMPAIGN_PAUSED', 'daily_budget' => '600'],
            ]],
            str_ends_with($path, '/insights') => ['data' => [['campaign_id' => '10001', 'spend' => '12.50', 'impressions' => '900', 'clicks' => '30', 'actions' => [['action_type' => 'lead', 'value' => '5'], ['action_type' => 'onsite_conversion.lead_grouped', 'value' => '5']]]]],
            default => [],
        });
    }

    private function support(array $more = []): void
    {
        Link::create(['name' => 'support', 'on' => true, 'secrets' => ['key' => 'made-up-support'], 'settings' => ['address' => 'https://support.example'] + $more]);
    }

    public function test_a_key_is_tried_kept_locked_used_and_never_shown(): void
    {
        $this->actingAs($this->sales)->getJson('/api/admin/connections')->assertForbidden();
        $this->putJson('/api/admin/connections/brevo', ['api_key' => 'x', 'from_email' => 'a@example.test'])->assertForbidden();

        $this->actingAs($this->admin)->putJson('/api/admin/connections/brevo', ['api_key' => 'wrong', 'from_email' => 'a@example.test'])->assertStatus(422)->assertJsonPath('message', 'Brevo refused the key. Nothing was changed.');
        $this->assertDatabaseCount('links', 0);
        $this->putJson('/api/admin/connections/brevo', ['api_key' => 'made-up-brevo', 'from_email' => 'a@example.test'])->assertOk()->assertJsonPath('set', true);
        $this->assertStringNotContainsString('made-up-brevo', (string) DB::table('links')->value('secrets'));

        $all = $this->getJson('/api/admin/connections')->assertOk();
        $this->assertStringNotContainsString('made-up-brevo', $all->getContent());
        $this->assertSame('made-up-brevo', config('services.brevo.api_key'));
        // An empty key box keeps the key.
        $this->putJson('/api/admin/connections/brevo', ['api_key' => '', 'from_email' => 'b@example.test'])->assertOk();
        $this->assertSame('made-up-brevo', Link::named('brevo')->secret('api_key'));
        $this->deleteJson('/api/admin/connections/brevo')->assertOk()->assertJsonPath('here', false);
        $this->putJson('/api/admin/connections/nothing', [])->assertNotFound();
    }

    public function test_saved_keys_stay_out_of_the_cached_settings(): void
    {
        Link::create(['name' => 'brevo', 'on' => true, 'secrets' => ['api_key' => 'made-up-brevo'], 'settings' => ['from_email' => 'a@example.test']]);
        config(['services.brevo.api_key' => 'from the server']);
        event(new CommandStarting('config:cache', new ArrayInput([]), new NullOutput));
        $this->assertSame('from the server', config('services.brevo.api_key'));
        event(new CommandStarting('crm:send-support-news', new ArrayInput([]), new NullOutput));
        $this->assertSame('made-up-brevo', config('services.brevo.api_key'));
    }

    public function test_support_is_connected_with_a_test_and_hears_what_it_should(): void
    {
        $this->actingAs($this->sales)->postJson('/api/support/notes', ['title' => 'x'])->assertStatus(409);
        Lead::create(['name' => 'Before', 'status' => 'new'])->update(['status' => LeadStatus::Qualified]);
        $this->assertDatabaseCount('support_notices', 0);

        $this->actingAs($this->admin)->putJson('/api/admin/connections/support', ['address' => 'https://support.example/', 'key' => 'wrong'])->assertStatus(422);
        $this->putJson('/api/admin/connections/support', ['address' => 'https://support.example/', 'key' => 'made-up-support'])->assertOk()->assertJsonPath('on', true);
        Http::assertSent(fn (Sent $r) => ($r->data()['event'] ?? '') === 'test');

        $lead = $this->actingAs($this->sales)->postJson('/api/leads', ['name' => 'Mint Leaf', 'phone' => '9800000021'])->json('id');
        $this->patchJson("/api/leads/{$lead}", ['status' => 'qualified'])->assertOk();
        // "A new lead" is off until somebody ticks it.
        $this->assertSame(['lead.yes'], SupportNotice::pluck('event')->all());
        $this->assertNotNull(SupportNotice::first()->sent_at);
        Http::assertSent(fn (Sent $r) => ($r->data()['event'] ?? '') === 'lead.yes' && $r['about']['name'] === 'Mint Leaf' && $r['id'] === SupportNotice::first()->uuid);

        $this->postJson('/api/support/notes', ['title' => 'Call them', 'urgent' => true, 'about' => ['type' => 'parcel', 'phone' => '9800000001']])->assertCreated();
        Http::assertSent(fn (Sent $r) => ($r->data()['event'] ?? '') === 'note' && $r['urgent'] === true && $r['from'] === $this->sales->name && $r['about']['parcel'] === null);

        $this->actingAs($this->admin)->patchJson('/api/admin/connections/support', ['on' => false])->assertOk()->assertJsonPath('on', false);
        $this->postJson('/api/support/notes', ['title' => 'x'])->assertStatus(409);
    }

    public function test_a_problem_is_news_once_and_an_old_one_never(): void
    {
        $this->support();
        $c = Client::create(['name' => 'Paper Lantern', 'mobile' => '9800000041', 'email' => 'p@example.test', 'status' => 'New']);
        VendorProblem::create(['client_id' => $c->id, 'kind' => 'cod', 'said_at' => now()->subDays(10), 'outside_id' => 'a']);
        $this->assertDatabaseCount('support_notices', 0);
        VendorProblem::create(['client_id' => $c->id, 'kind' => 'cod', 'said_at' => now()->subHour(), 'outside_id' => 'b']);
        VendorProblem::create(['client_id' => $c->id, 'kind' => 'cod', 'said_at' => now(), 'outside_id' => 'c']);
        VendorProblem::create(['name_key' => 'mint leaf', 'kind' => 'pickup', 'said_at' => now(), 'outside_id' => 'd', 'parcels' => ['AB12CD34']]);
        $this->assertSame(['Paper Lantern: COD not received', 'Mint Leaf: Pickup missed'], SupportNotice::orderBy('id')->get()->pluck('body.title')->all());
        $this->assertSame('AB12CD34', SupportNotice::latest('id')->first()->body['about']['parcel']);
    }

    public function test_news_that_is_not_taken_is_tried_again_and_then_given_up(): void
    {
        $this->support();
        $this->supportSays = 503;
        $this->actingAs($this->sales)->postJson('/api/support/notes', ['title' => 'x'])->assertCreated();
        $this->assertSame(1, SupportNotice::first()->tries);
        $this->assertSame('The support system answered with an error (503).', Link::named('support')->problem);
        $this->artisan('crm:send-support-news');
        $this->assertSame(1, SupportNotice::first()->tries, 'not before its time');
        foreach ([1, 5, 30, 120] as $m) {
            $this->travel($m + 1)->minutes();
            $this->artisan('crm:send-support-news');
        }
        $this->assertSame([5, null], [SupportNotice::first()->tries, SupportNotice::first()->next_at]);
        $this->travel(3)->hours();
        $this->artisan('crm:send-support-news');
        $this->assertSame(5, SupportNotice::first()->tries);

        $this->supportSays = 200;
        $this->postJson('/api/support/notes', ['title' => 'y'])->assertCreated();
        $this->assertNull(Link::named('support')->problem);
    }

    public function test_parcel_search_shows_steps_and_nothing_about_the_customer(): void
    {
        $r = $this->actingAs($this->sales)->postJson('/api/parcels/find', ['phone' => '+977 980-0000001'])->assertOk()->assertJsonPath('parcels.0.shop', 'Paper Lantern')->assertJsonPath('can_tell_support', false);
        foreach (['999', 'Somebody', 'rider'] as $private) {
            $this->assertStringNotContainsString($private, $r->getContent());
        }
        $this->postJson('/api/parcels/find', ['phone' => '9800000002'])->assertOk()->assertJsonPath('parcels', []);
        $this->postJson('/api/parcels/find', ['phone' => '123'])->assertStatus(422);
    }

    public function test_meta_ads_are_read_and_changed_only_within_the_limit(): void
    {
        $this->actingAs($this->sales)->getJson('/api/admin/ads')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/admin/ads')->assertExactJson(['connected' => false]);
        $this->putJson('/api/admin/connections/meta_ads', ['account_id' => 'act_1234567', 'access_token' => 'nope-nope'])->assertStatus(422);
        $this->putJson('/api/admin/connections/meta_ads', ['account_id' => 'act_1234567', 'access_token' => 'made-up-meta'])->assertOk()->assertJsonPath('account', 'Packrs test account');

        $r = $this->getJson('/api/admin/ads')->assertOk()->assertJsonPath('campaigns.0.daily', 5)->assertJsonPath('campaigns.0.numbers.last_7d.leads', 5)->assertJsonPath('campaigns.0.numbers.last_7d.spend', 12.5);
        $this->assertStringNotContainsString('made-up-meta', $r->getContent());

        // Pausing is always possible. Anything that can spend is not.
        $this->patchJson('/api/admin/ads/10002', ['on' => true])->assertStatus(422);
        $this->patchJson('/api/admin/ads/10001', ['daily' => 6])->assertStatus(422);
        $this->patchJson('/api/admin/ads/10001', ['on' => false])->assertOk();
        $this->assertSame([['10001' => ['status' => 'PAUSED']]], $this->changed);

        $this->patchJson('/api/admin/ads/settings', ['may_change' => true])->assertStatus(422);
        $this->patchJson('/api/admin/ads/settings', ['most_daily' => 10])->assertOk();
        $this->patchJson('/api/admin/ads/settings', ['may_change' => true])->assertOk();
        $this->patchJson('/api/admin/ads/10001', ['daily' => 11])->assertStatus(422);
        $this->patchJson('/api/admin/ads/10002', ['on' => true])->assertStatus(422)->assertJsonPath('message', 'It could spend 13 USD a day, more than the 10 you set.');
        $this->patchJson('/api/admin/ads/10003', ['on' => true])->assertStatus(422);
        $this->patchJson('/api/admin/ads/10002', ['daily' => 5])->assertStatus(422);
        $this->patchJson('/api/admin/ads/99999', ['on' => false])->assertStatus(422);
        $this->assertCount(1, $this->changed);
        $this->patchJson('/api/admin/ads/20001', ['daily' => 7.5])->assertOk();
        $this->assertEquals(['20001' => ['daily_budget' => 750]], $this->changed[1]);
    }
}
