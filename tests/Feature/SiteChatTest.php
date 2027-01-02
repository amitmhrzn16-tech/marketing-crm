<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\AgentCase;
use App\Models\ContactStop;
use App\Models\Lead;
use App\Models\SlackConfig;
use App\Models\User;
use App\Services\SiteChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The chat on the website, and its report in Slack. Every shop and number is made up. */
class SiteChatTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'made-up-secret';

    private const VISITOR = 'visitor-0000000000000001';

    /** @var list<array> what went to Slack */
    private array $slack = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-02 06:00:00');
        config(['services.website.leads_secret' => self::SECRET, 'services.website.url' => 'https://website.test']);
        Queue::fake();
        Mail::fake();
        Http::fake(function (Sent $r) {
            if ($r->url() === 'https://website.test/api/v1/rates') {
                return Http::response(json_decode((string) file_get_contents(base_path('tests/fixtures/website-rates.json')), true));
            }
            $this->assertSame('https://slack.test/marketing', $r->url());
            $this->slack[] = $r->data();

            return Http::response('ok');
        });
        SlackConfig::query()->updateOrCreate(['channel' => 'marketing'], ['enabled' => true, 'webhook_url' => 'https://slack.test/marketing', 'events' => ['chat.finished']]);
        Agent::lead()->update(['site_chat' => true]);
    }

    protected function tearDown(): void
    {
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
        parent::tearDown();
    }

    private function say(string $text, string $visitor = self::VISITOR, ?string $signature = null): TestResponse
    {
        $body = json_encode(['visitor' => $visitor, 'text' => $text, 'page' => '/rates'], JSON_UNESCAPED_UNICODE);

        return $this->call('POST', '/api/webhooks/leads/chat', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PACKRS_SIGNATURE' => $signature ?? 'sha256='.hash_hmac('sha256', $body, self::SECRET)], content: $body);
    }

    private function report(): int
    {
        return app(SiteChat::class)->reportQuiet();
    }

    public function test_switched_off_it_answers_nobody(): void
    {
        Agent::lead()->update(['site_chat' => false]);
        $this->say('Namaste')->assertStatus(503);
        $this->assertSame(0, AgentCase::count());
    }

    public function test_without_the_right_signature_nobody_gets_in(): void
    {
        $this->say('Namaste', signature: 'sha256=wrong')->assertUnauthorized();
        $this->say('Namaste', visitor: 'short')->assertUnprocessable();
        $this->say(str_repeat('a', 501))->assertUnprocessable();
        $this->assertSame(0, AgentCase::count());
    }

    public function test_the_link_made_on_the_page_is_what_the_website_signs_with(): void
    {
        config(['services.website.leads_secret' => null]);
        $this->say('Namaste')->assertStatus(503);
        $this->actingAs(User::create(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::Admin, 'is_active' => true]), 'sanctum');
        $this->getJson('/api/admin/agents/lead')->assertJson(['website_on' => false, 'slack_on' => true]);
        $link = $this->postJson('/api/admin/agents/lead/website-link')->assertOk()->json('link');
        $this->assertMatchesRegularExpression('~/api/webhooks/leads/chat\?key=[A-Za-z0-9]{48}$~', $link);
        $key = substr($link, -48);
        $this->assertStringNotContainsString($key, $this->getJson('/api/admin/agents/lead')->assertJson(['website_on' => true])->getContent());
        $this->assertStringNotContainsString($key, json_encode(\Illuminate\Support\Facades\DB::table('links')->get()));
        $ask = fn (string $body, string $k) => $this->call('POST', '/api/webhooks/leads/chat', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_PACKRS_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, $k)], content: $body);
        $ask('{"check":true}', $key)->assertOk()->assertExactJson(['ok' => true, 'chat' => true]);
        $ask('{"check":true}', self::SECRET)->assertUnauthorized();
        $this->assertSame(0, AgentCase::count());
        // A new link ends the old one.
        $this->postJson('/api/admin/agents/lead/website-link')->assertOk();
        $ask('{"check":true}', $key)->assertUnauthorized();
    }

    public function test_a_talk_ends_as_a_lead_and_one_report(): void
    {
        $this->assertSame(['Mero pasal cha', 'Rate herna', 'Joke sunau na'], $this->say('Namaste')->assertOk()->json('taps'));
        $this->say('Dhilo pugcha')->assertOk();
        $this->say('Huncha, try garau')->assertOk();
        $this->say('Kalanki')->assertOk();
        $this->say('9800000041')->assertOk()->assertJson(['stage' => 'ready']);
        $this->assertSame([1, 0], [AgentCase::count(), $this->report()]);
        $this->travel(11)->minutes();
        $this->assertSame(1, $this->report());
        $this->assertSame(0, $this->report());

        $lead = Lead::sole();
        $this->assertSame(['9800000041', 'website_chat'], [$lead->phone, $lead->source]);
        $case = AgentCase::sole();
        $this->assertSame($lead->id, $case->lead_id);
        $this->assertStringContainsString('Left this number for a call', $case->agreed_how);
        $text = json_encode($this->slack, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['*Hot*', 'Kalanki', '9800000041', 'Parcels come late', 'Call to arrange the first pickup', 'Shop: Namaste', 'Started on /rates'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        // "Thanks" afterwards is no news, and a new wish is.
        $this->say('thank you');
        $this->travel(11)->minutes();
        $this->assertSame(0, $this->report());
        $this->say('mero parcel harayo');
        $this->travel(3)->minutes();
        $this->assertSame(1, $this->report());
    }

    public function test_a_complaint_is_told_sooner_and_tags_nobody(): void
    {
        $this->say('<!channel> your rider lost my parcel & ```x```');
        $this->travel(3)->minutes();
        $this->assertSame(1, $this->report());
        $text = json_encode($this->slack, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('*Serious:* A complaint', $text);
        $this->assertStringNotContainsString('<!channel>', $text);
        $this->assertStringContainsString('&lt;!channel&gt;', $text);
        $this->assertSame(0, Lead::count());
    }

    public function test_who_only_looks_for_a_parcel_makes_no_report_and_no_lead(): void
    {
        $this->say('mero parcel kaha pugyo?')->assertOk()->assertSee('Track');
        $this->travel(20)->minutes();
        $this->assertSame([0, 0, []], [$this->report(), Lead::count(), $this->slack]);
    }

    public function test_a_lead_that_is_there_already_is_not_made_twice(): void
    {
        $lead = Lead::withoutEvents(fn () => Lead::create(['name' => 'Typed by sales', 'phone' => '9779800000041', 'source' => 'import']));
        foreach (['visitor-0000000000000001', 'visitor-0000000000000002'] as $v) {
            $this->say('call me on 9800000041', $v);
        }
        $this->travel(11)->minutes();
        $this->assertSame(2, $this->report());
        $this->assertSame([1, 'Typed by sales'], [Lead::count(), $lead->fresh()->name]);
        $this->assertSame(1, AgentCase::where('lead_id', $lead->id)->count());
    }

    public function test_stop_is_kept_for_the_number_it_left(): void
    {
        $this->say('Namaste, 9800000041');
        $this->say('STOP')->assertJson(['stage' => 'stopped']);
        $this->say('hello?')->assertOk()->assertJson(['reply' => null]);
        $this->travel(11)->minutes();
        $this->report();
        $this->assertSame('9800000041', ContactStop::sole()->phone);
        $this->assertSame(0, Lead::count());
    }

    public function test_slack_switched_off_or_down_breaks_nothing(): void
    {
        SlackConfig::query()->update(['enabled' => false]);
        $this->say('we use Pathao, 9800000041');
        $this->travel(11)->minutes();
        $this->assertSame([1, [], 1], [$this->report(), $this->slack, Lead::count()]);
    }

    public function test_a_very_long_talk_gets_no_more_answers(): void
    {
        foreach (range(1, 70) as $i) {
            $last = $this->say("Pokhara kati? {$i}");
        }
        $this->assertNull($last->json('reply'));
        $this->assertLessThanOrEqual(80, AgentCase::sole()->messages()->count());
    }

    public function test_an_admin_sees_the_talks_and_has_the_switch(): void
    {
        $this->say('Namaste');
        $u = fn (UserRole $role) => $this->actingAs(User::create(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]), 'sanctum');
        $u(UserRole::SalesMarketing);
        $this->patchJson('/api/admin/agents/lead/site-chat', ['on' => false])->assertForbidden();
        $u(UserRole::Admin);
        $page = $this->getJson('/api/admin/agents/lead')->assertOk()->assertJson(['site_chat' => true])->assertJsonCount(1, 'talks')->assertJsonCount(0, 'practice')->assertJsonCount(0, 'cases');
        $this->deleteJson('/api/admin/agents/lead/practice/'.$page->json('talks.0.id'))->assertNotFound();
        $this->patchJson('/api/admin/agents/lead/site-chat', ['on' => false])->assertOk()->assertJson(['site_chat' => false])->assertJsonPath('changes.0.what', 'Switched off the website chat');
        $this->say('Pokhara?')->assertStatus(503);
    }

    public function test_a_first_message_starts_a_practice_chat_as_that_shop(): void
    {
        $this->actingAs(User::create(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::Admin, 'is_active' => true]), 'sanctum');
        $shop = $this->getJson('/api/admin/agents/lead')->assertJsonCount(8, 'shops')->json('shops.0');
        $chat = $this->postJson('/api/admin/agents/lead/opener', ['shop' => $shop['name'], 'site' => $shop['site'], 'problems' => $shop['problems'], 'asks' => $shop['asks'], 'lang' => 'ne'])
            ->assertOk()->assertJsonPath('messages.0.text', $shop['opener']['ne']);
        $this->postJson('/api/admin/agents/lead/practice', ['chat_id' => $chat->json('id'), 'text' => 'hudaina'])->assertOk()->assertJson(['stage' => 'stopped']);
    }
}
