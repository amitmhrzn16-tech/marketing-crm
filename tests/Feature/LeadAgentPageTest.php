<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\AgentCase;
use App\Models\AutomationTrigger;
use App\Models\Client;
use App\Models\ContactStop;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadAgent\Sop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The Lead agent's page, and the website's pickup requests. Every shop and number is made up. */
class LeadAgentPageTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'made-up-secret';

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-02 06:00:00');
        config(['services.website.leads_secret' => self::SECRET, 'services.website.url' => 'https://website.test']);
        Queue::fake();
        Mail::fake();
        Http::fake(fn (Sent $r) => $r->url() === 'https://website.test/api/v1/rates'
            ? Http::response($this->status === 200 ? json_decode((string) file_get_contents(base_path('tests/fixtures/website-rates.json')), true) : [], $this->status)
            : $this->fail("Asked {$r->url()}"));
        // An automation that would send an SMS to each new or changed lead. It has to stay quiet.
        $by = User::create(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => 'Sample-pass-1', 'role' => UserRole::Admin, 'is_active' => true])->id;
        foreach (['lead.created', 'lead.status_changed', 'lead.assigned'] as $event) {
            AutomationTrigger::create(['created_by' => $by, 'name' => "Welcome on {$event}", 'event' => $event, 'action' => 'send_sms', 'action_payload' => ['body' => 'Hello'], 'is_active' => true]);
        }
    }

    protected function tearDown(): void
    {
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
        parent::tearDown();
    }

    private function as(UserRole $role): User
    {
        $u = User::create(['name' => 'Sample '.$role->value, 'email' => uniqid().'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]);
        $this->actingAs($u, 'sanctum');

        return $u;
    }

    private function book(array $x = [], ?string $signature = null): TestResponse
    {
        $body = json_encode($x + ['id' => 7, 'name' => 'Paper Lantern Gifts', 'phone' => '+977 980-0000041', 'email' => null, 'address' => 'Koteshwor, Kathmandu', 'business_registered' => true,
            'business_type' => 'Gifts', 'avg_volume' => '10 to 20 a day', 'notes' => null, 'ip_address' => '203.0.113.9', 'user_agent' => 'Sample', 'submitted_at' => '2027-01-01T10:00:00+05:45'], JSON_UNESCAPED_UNICODE);

        return $this->call('POST', '/api/webhooks/leads/website', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PACKRS_SIGNATURE' => $signature ?? 'sha256='.hash_hmac('sha256', $body, self::SECRET)], content: $body);
    }

    public function test_a_pickup_request_becomes_one_lead_with_one_case_and_when_it_agreed(): void
    {
        Agent::lead()->update(['mode' => 'off']);
        $this->book()->assertOk()->assertJson(['ok' => true, 'result' => 'new']);
        $lead = Lead::sole();
        $this->assertSame(['Paper Lantern Gifts', '9800000041', 'website_pickup', 'new'], [$lead->name, $lead->phone, $lead->source, $lead->status->value]);
        $this->assertStringNotContainsString('203.0.113.9', json_encode($lead->raw_scraped_payload));
        $case = AgentCase::sole();
        $this->assertSame('2027-01-01 04:15:00', $case->agreed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('pickup form', $case->agreed_how);
        $this->assertSame(['in'], $case->messages->pluck('way')->all());

        // The same one again changes nothing, and another from the same number joins the case.
        $this->book()->assertJson(['result' => 'repeat', 'lead_id' => $lead->id]);
        $this->book(['id' => 8, 'phone' => '9800000041', 'submitted_at' => '2027-01-02T10:00:00+05:45'])->assertJson(['result' => 'known', 'lead_id' => $lead->id]);
        $this->assertSame([1, 1, 2], [Lead::count(), AgentCase::count(), $case->messages()->count()]);
        // An older one sent again later doesn't turn the day back.
        $this->book(['id' => 3, 'submitted_at' => '2026-10-01T10:00:00+05:45'])->assertOk();
        $this->assertSame('2027-01-02', $case->fresh()->agreed_at->format('Y-m-d'));
    }

    public function test_a_lead_kept_the_long_way_before_is_the_same_lead(): void
    {
        $lead = Lead::withoutEvents(fn () => Lead::create(['name' => 'Typed by sales', 'phone' => '9779800000041', 'source' => 'import']));
        $this->book()->assertJson(['result' => 'known', 'lead_id' => $lead->id]);
        $this->assertSame('Typed by sales', $lead->fresh()->name);
    }

    public function test_without_the_right_signature_nothing_gets_in(): void
    {
        $this->book(signature: 'sha256=wrong')->assertUnauthorized();
        $this->book(signature: '')->assertUnauthorized();
        config(['services.website.leads_secret' => '']);
        $this->book()->assertStatus(503);
        $this->book(signature: 'sha256='.hash_hmac('sha256', '', ''))->assertStatus(503);
        $this->assertSame(0, Lead::count());
    }

    public function test_a_request_without_a_name_or_number_is_refused(): void
    {
        $this->book(['phone' => ''])->assertUnprocessable();
        $this->book(['name' => null])->assertUnprocessable();
        $this->assertSame(0, Lead::count());
    }

    public function test_on_practice_it_writes_a_first_answer_from_what_the_form_says(): void
    {
        Agent::lead()->update(['mode' => 'practice']);
        $this->book()->assertOk();
        $out = AgentCase::sole()->messages->where('way', 'out');
        $this->assertCount(1, $out);
        // The form told it the rest, so it asks only where the parcels go.
        $this->assertStringContainsString('pickup request paiyo', $out->first()->text);
        $this->assertStringContainsString('parcel kata jancha?', $out->first()->text);
        $this->book(['id' => 9])->assertOk();
        $this->assertSame(1, AgentCase::sole()->messages()->where('way', 'out')->count());
    }

    public function test_switched_off_it_writes_nothing(): void
    {
        Agent::lead()->update(['mode' => 'off']);
        $this->book()->assertOk();
        $this->assertSame(0, AgentCase::sole()->messages()->where('way', 'out')->count());
    }

    public function test_who_said_stop_is_a_vendor_has_no_mobile_or_wrote_a_note_goes_to_a_person(): void
    {
        Agent::lead()->update(['mode' => 'practice']);
        ContactStop::create(['phone' => '9800000041', 'how' => 'test', 'created_at' => now()]);
        Client::withoutEvents(fn () => tap(new Client(['name' => 'Old Giant Store', 'mobile' => '9800000021', 'email' => 'a@example.test', 'status' => 'Added', 'onboarding_date' => now()]), fn ($c) => $c->forceFill(['phone_normalized' => '9800000021'])->save()));
        $this->book();
        $this->book(['id' => 20, 'phone' => '9800000021']);
        $this->book(['id' => 21, 'phone' => '01-4000000']);
        $this->book(['id' => 22, 'phone' => '9800000022', 'notes' => 'Our parcels were lost by you before']);
        $this->assertSame(['Said STOP before, and now asked for a pickup', 'The number of Old Giant Store, a vendor already', 'The number is no Nepali mobile', 'Wrote a note, so a person reads it first'], AgentCase::orderBy('id')->pluck('why')->all());
        $this->assertSame(['person'], AgentCase::distinct()->pluck('stage')->all());
        $this->assertDatabaseMissing('agent_messages', ['way' => 'out']);
    }

    public function test_only_an_admin_sees_the_page(): void
    {
        $this->getJson('/api/admin/agents/lead')->assertUnauthorized();
        $this->as(UserRole::SalesMarketing);
        $this->getJson('/api/admin/agents/lead')->assertForbidden();
        $this->postJson('/api/admin/agents/lead/practice', ['text' => 'hi'])->assertForbidden();
    }

    public function test_the_switch_has_only_off_and_practice(): void
    {
        $this->as(UserRole::Admin);
        $this->getJson('/api/admin/agents/lead')->assertOk()->assertJson(['mode' => 'practice', 'site_chat' => true, 'version' => 1, 'sop' => ['person' => ['name' => '', 'phone' => '9802375593']], 'rates' => ['places' => 18, 'problem' => null]]);
        $this->patchJson('/api/admin/agents/lead', ['mode' => 'live'])->assertUnprocessable();
        $this->patchJson('/api/admin/agents/lead', ['mode' => 'test'])->assertUnprocessable();
        $this->patchJson('/api/admin/agents/lead', ['mode' => 'off'])->assertOk()->assertJson(['mode' => 'off'])->assertJsonPath('changes.0.what', 'Switched off');
        $this->patchJson('/api/admin/agents/lead', ['mode' => 'practice'])->assertOk()->assertJsonPath('changes.0.what', 'Switched to Practice');
    }

    public function test_the_sop_page_is_saved_with_who_and_when_and_not_over_a_newer_one(): void
    {
        $u = $this->as(UserRole::Admin);
        $sop = Sop::first();
        $sop['talk'][0]['ne'] = 'Chiya khanu bhayo? 😄';
        $sop['person'] = ['name' => 'Sample Person', 'phone' => '9800000011'];
        $this->putJson('/api/admin/agents/lead', ['version' => 1, 'sop' => $sop])->assertOk()->assertJson(['version' => 2])->assertJsonPath('changes.0.by', $u->name)->assertJsonCount(2, 'changes');
        $this->assertEquals($sop, Agent::lead()->sop);
        $this->putJson('/api/admin/agents/lead', ['version' => 1, 'sop' => Sop::first()])->assertConflict();
        $this->postJson('/api/admin/agents/lead/practice', ['text' => 'Namaste'])->assertOk()->assertSee('Chiya khanu bhayo?');
    }

    public function test_a_promise_cannot_be_saved_on_the_page(): void
    {
        $this->as(UserRole::Admin);
        foreach (['10% discount dinchau', 'We guarantee delivery', 'Send it to our eSewa'] as $text) {
            $sop = Sop::first();
            $sop['facts'][0]['en'] = $text;
            $this->putJson('/api/admin/agents/lead', ['version' => 1, 'sop' => $sop])->assertUnprocessable();
        }
        $sop = Sop::first();
        $sop['person']['phone'] = 'call me';
        $this->putJson('/api/admin/agents/lead', ['version' => 1, 'sop' => $sop])->assertUnprocessable()->assertJsonValidationErrors('sop.person.phone');
        $this->assertSame(1, Agent::lead()->version);
    }

    public function test_a_practice_chat_goes_on_and_belongs_to_who_started_it(): void
    {
        $this->as(UserRole::Admin);
        $chat = $this->postJson('/api/admin/agents/lead/practice', ['text' => 'Dharan samma kati parcha?'])->assertOk()->assertJson(['known' => ['prices' => 'Dharan']]);
        $this->assertStringContainsString('Rs 170', $chat->json('messages.1.text'));
        $this->postJson('/api/admin/agents/lead/practice', ['chat_id' => $chat->json('id'), 'text' => 'our shop is Everest Gifts'])->assertOk()->assertJson(['known' => ['shop' => 'Everest Gifts']])->assertJsonCount(4, 'messages');
        $this->assertSame(0, Lead::count());
        $this->as(UserRole::Admin);
        $this->postJson('/api/admin/agents/lead/practice', ['chat_id' => $chat->json('id'), 'text' => 'hi'])->assertNotFound();
        $this->deleteJson('/api/admin/agents/lead/practice/'.$chat->json('id'))->assertNotFound();
    }

    public function test_a_leads_case_is_no_practice_chat(): void
    {
        $this->book();
        $this->as(UserRole::Admin);
        $id = AgentCase::sole()->id;
        $this->postJson('/api/admin/agents/lead/practice', ['chat_id' => $id, 'text' => 'hi'])->assertNotFound();
        $this->deleteJson("/api/admin/agents/lead/practice/{$id}")->assertNotFound();
    }

    public function test_every_made_up_chat_goes_as_it_should(): void
    {
        $this->as(UserRole::Admin);
        $r = $this->postJson('/api/admin/agents/lead/examples')->assertOk();
        $this->assertSame([], array_values(array_map(fn ($x) => [$x['name'], $x['wrong']], array_filter($r->json('rows'), fn ($x) => $x['wrong'] !== []))));
        $this->assertSame([94, 94, 0], [$r->json('chats'), $r->json('right'), $r->json('wrong_prices')]);
    }

    public function test_without_the_websites_list_it_gives_no_price_outside_the_valley(): void
    {
        $this->status = 500;
        $this->as(UserRole::Admin);
        $this->getJson('/api/admin/agents/lead')->assertOk()->assertJsonPath('rates.places', 0);
        $this->postJson('/api/admin/agents/lead/practice', ['text' => 'Dharan samma kati parcha?'])->assertOk()->assertDontSee('Rs ');
        $this->postJson('/api/admin/agents/lead/examples')->assertStatus(503);
        Http::assertSentCount(1);
    }

    public function test_an_old_price_list_serves_two_days_and_no_longer(): void
    {
        $this->as(UserRole::Admin);
        $this->getJson('/api/admin/agents/lead')->assertJsonPath('rates.places', 18);
        $this->status = 500;
        $this->travel(47)->hours();
        $this->getJson('/api/admin/agents/lead')->assertJsonPath('rates.places', 18);
        $this->travel(2)->hours();
        $this->getJson('/api/admin/agents/lead')->assertJsonPath('rates.places', 0);
    }

    public function test_stop_is_kept_by_number_also_when_the_lead_is_deleted(): void
    {
        $this->book();
        $u = $this->as(UserRole::Admin);
        $case = AgentCase::sole();
        $this->putJson("/api/admin/agents/cases/{$case->id}/stop", ['on' => true])->assertOk()->assertJsonPath('cases.0.stopped', true)->assertJsonPath('cases.0.stage', 'stopped');
        $this->assertSame($u->id, ContactStop::sole()->user_id);
        Lead::withoutEvents(fn () => Lead::sole()->delete());
        $this->assertSame([0, '9800000041'], [AgentCase::count(), ContactStop::sole()->phone]);
        // It asks for a pickup once more: a person looks, the agent writes nothing.
        Agent::lead()->update(['mode' => 'practice']);
        $this->book(['id' => 30])->assertOk();
        $this->assertSame('person', AgentCase::sole()->stage);
        $this->putJson('/api/admin/agents/cases/'.AgentCase::sole()->id.'/stop', ['on' => false])->assertOk()->assertJsonPath('cases.0.stopped', false)->assertJsonPath('cases.0.stage', 'person');
    }

    public function test_its_code_has_no_way_to_send(): void
    {
        $files = [...glob(app_path('Services/LeadAgent/*.php')), app_path('Http/Controllers/LeadAgentController.php'), app_path('Http/Controllers/WebsiteLeadController.php')];
        $this->assertGreaterThan(7, count($files));
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/Services\\\\(Whats|Whatchimp|Aakash|Brevo|Sms|Message|Automation|Slack|Omni|Support)|Mail::|Notification::|dispatch\(|Http::(?!acceptJson\(\)->timeout\(10\)->get)/', (string) file_get_contents($file), basename($file));
        }
    }
}
