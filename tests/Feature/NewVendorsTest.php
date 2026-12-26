<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\CodCashout;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A shop typed once: asked for by sales, approved by an admin, handed to accounting. All shops are made up. */
class NewVendorsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://accounts.test/api/marketing/new-vendors';

    private const SHOP = ['name' => 'Mint Leaf Skincare', 'mobile' => '980-0000021', 'email' => 'mint@example.com', 'owner_first_name' => 'Asha',
        'owner_last_name' => 'Sample', 'city' => 'Lalitpur', 'branch' => 'Head Office', 'address' => 'Sample Road', 'business_type' => 'Beauty'];

    private string $mode = 'live';

    /** @var array{int, array} what accounting says to a vendor handed in or asked about */
    private array $says = [201, ['state' => 'approved', 'steps' => ['accounting' => ['state' => 'not started', 'note' => ''], 'dms' => ['state' => 'not started', 'note' => '']]]];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.accounting.new_vendors_url' => self::URL, 'services.accounting.api_token' => 'sample-key',
            'services.accounting.vendors_url' => 'https://accounts.test/api/marketing/vendors']);
        Http::fake(fn (Sent $r) => match (true) {
            $r->url() === self::URL.'/setup' => $this->mode === '' ? Http::response([], 500) : Http::response(['mode' => $this->mode, 'cities' => ['Kathmandu', 'Lalitpur'], 'branches' => ['Head Office']]),
            $r->url() === self::URL.'/check' => Http::response(['wrong' => [], 'same' => [], 'close' => ['dms' => [['name' => 'Mint Leaf Skin Care', 'phone' => '980-0000099']]], 'unchecked' => []]),
            default => Http::response($this->says[1], $this->says[0]),
        });
    }

    private function as(UserRole $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    private function asked(): Client
    {
        $this->as(UserRole::SalesMarketing);
        $id = $this->postJson('/api/vendors', self::SHOP)->assertCreated()->json('id');
        $this->as(UserRole::Admin);

        return Client::findOrFail($id);
    }

    /** @return list<string> */
    private function toAccounting(): array
    {
        return Http::recorded(fn (Sent $r) => str_starts_with($r->url(), 'https://accounts.test/'))->map(fn ($x) => $x[0]->url())->values()->all();
    }

    public function test_asking_sends_nothing_out(): void
    {
        $this->assertSame('waiting', $this->asked()->vendor_state->value);
        $this->assertSame([], $this->toAccounting());
    }

    public function test_only_an_admin_approves(): void
    {
        $client = $this->asked();
        $this->as(UserRole::SalesMarketing);
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertForbidden();
        $this->postJson("/api/admin/vendors/{$client->id}/again")->assertForbidden();
        $this->assertSame([], $this->toAccounting());
    }

    public function test_an_approved_vendor_goes_to_accounting_once_and_is_followed(): void
    {
        $client = $this->asked();
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertOk()->assertJsonPath('vendor_state', 'approved');
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertStatus(409);
        Http::assertSent(fn (Sent $r) => $r->url() === self::URL && $r['ref'] === "client-{$client->id}" && $r['vendor']['shop'] === 'Mint Leaf Skincare'
            && $r['vendor']['lastName'] === 'Sample' && $r->hasHeader('Authorization', 'Bearer sample-key'));

        // The older sync leaves it alone while it is on its way.
        $this->assertNotContains('https://accounts.test/api/marketing/vendors', $this->toAccounting());

        $this->says = [200, ['state' => 'done', 'steps' => ['accounting' => ['state' => 'made', 'note' => ''], 'dms' => ['state' => 'made', 'note' => '']]]];
        $this->artisan('crm:follow-new-vendors')->assertSuccessful();
        $this->assertSame('done', $client->refresh()->vendor_state->value);
        $this->getJson('/api/vendors/path')->assertJson(['accounting' => 1, 'dms' => 1, 'waiting' => 0]);
        $this->assertCount(1, Http::recorded(fn (Sent $r) => $r->url() === self::URL));
    }

    public function test_when_accounting_is_down_the_yes_is_kept_and_tried_again(): void
    {
        $client = $this->asked();
        $this->says = [500, []];
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertOk()->assertJsonPath('vendor_state', 'approved')->assertJsonPath('vendor_steps', null);
        $this->says = [201, ['state' => 'practised', 'steps' => ['accounting' => ['state' => 'would make', 'note' => ''], 'dms' => ['state' => 'would make', 'note' => '']]]];
        $this->artisan('crm:follow-new-vendors');
        $this->assertSame('practised', $client->refresh()->vendor_state->value);
    }

    public function test_switched_off_in_accounting_leaves_it_waiting(): void
    {
        $client = $this->asked();
        $this->mode = 'off';
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertStatus(409)->assertJsonFragment(['message' => 'Making new vendors is switched off in accounting, so this vendor still waits.']);
        $this->assertSame('waiting', $client->refresh()->vendor_state->value);
    }

    public function test_a_no_stops_it_until_an_admin_corrects_it(): void
    {
        $client = $this->asked();
        $this->says = [200, ['state' => 'needs a person', 'steps' => ['accounting' => ['state' => 'made', 'note' => ''], 'dms' => ['state' => 'needs a person', 'note' => 'The email is used there.']]]];
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertJsonPath('vendor_state', 'needs a person');

        $this->as(UserRole::SalesMarketing);
        $this->patchJson("/api/vendors/{$client->id}", ['email' => 'other@example.com'])->assertStatus(409);
        $this->as(UserRole::Admin);
        $this->patchJson("/api/vendors/{$client->id}", ['email' => 'other@example.com'])->assertOk()->assertJsonPath('vendor_state', 'needs a person');
        $this->says = [200, ['state' => 'approved', 'steps' => ['accounting' => ['state' => 'made', 'note' => ''], 'dms' => ['state' => 'not started', 'note' => '']]]];
        $this->postJson("/api/admin/vendors/{$client->id}/again")->assertOk()->assertJsonPath('vendor_state', 'approved');
        Http::assertSent(fn (Sent $r) => str_ends_with($r->url(), '/again') && $r['vendor']['email'] === 'other@example.com');
    }

    public function test_sent_back_with_a_reason_and_asked_again(): void
    {
        $client = $this->asked();
        $this->postJson("/api/admin/vendors/{$client->id}/back", ['why' => 'Which branch?'])->assertOk()->assertJsonPath('vendor_state', 'back')->assertJsonPath('vendor_note', 'Which branch?');
        $this->as(UserRole::SalesMarketing);
        $this->patchJson("/api/vendors/{$client->id}", ['branch' => 'Head Office'])->assertOk()->assertJsonPath('vendor_state', 'waiting')->assertJsonPath('vendor_note', null);
    }

    public function test_the_same_number_is_not_typed_twice(): void
    {
        $this->asked();
        $this->postJson('/api/vendors', ['mobile' => '+977 9800000021', 'email' => 'two@example.com'] + self::SHOP)
            ->assertStatus(422)->assertJsonPath('errors.mobile.0', 'This number is already here: Mint Leaf Skincare.');
        $this->postJson('/api/vendors/check', ['mobile' => '9800000021'])->assertOk()->assertJsonPath('here.name', 'Mint Leaf Skincare')
            ->assertJsonPath('close.dms.0.name', 'Mint Leaf Skin Care');
    }

    public function test_the_older_form_and_a_converted_lead_wait_for_the_missing_details(): void
    {
        $this->as(UserRole::Admin);
        $this->postJson('/api/clients', ['name' => 'Corner Sock Shop', 'mobile' => '9800000022', 'email' => 'sock@example.com'])->assertCreated()->assertJsonPath('vendor_state', 'incomplete');
        $lead = Lead::create(['name' => 'River Stone Jewels', 'phone' => '9800000023', 'source' => 'instagram', 'status' => 'qualified']);
        $id = $this->postJson("/api/leads/{$lead->id}/convert-to-client")->assertCreated()->json('client.id');
        $this->getJson("/api/vendors/{$id}")->assertJsonPath('vendor_state', 'incomplete')->assertJsonFragment(['Email is missing.']);
        $this->postJson("/api/admin/vendors/{$id}/approve")->assertStatus(409);
        $this->assertSame([], $this->toAccounting());
    }

    public function test_a_lead_becomes_a_vendor_with_what_was_typed(): void
    {
        $this->as(UserRole::SalesMarketing);
        $lead = Lead::create(['name' => 'Mint Leaf', 'phone' => '9800000021', 'source' => 'instagram', 'status' => 'qualified']);
        $this->postJson('/api/vendors', self::SHOP + ['lead_id' => $lead->id])->assertCreated();
        $this->assertSame('converted', $lead->refresh()->status->value);
    }

    public function test_without_the_address_everything_is_as_it_was(): void
    {
        config(['services.accounting.new_vendors_url' => '']);
        $this->as(UserRole::Admin);
        $this->postJson('/api/clients', ['name' => 'Corner Sock Shop', 'mobile' => '9800000022', 'email' => 'sock@example.com'])->assertCreated()->assertJsonPath('vendor_state', null);
        Http::assertSent(fn (Sent $r) => str_ends_with($r->url(), '/marketing/vendors'));
        $this->postJson('/api/vendors', self::SHOP)->assertCreated()->assertJsonPath('vendor_state', null);
        $this->assertCount(2, $this->toAccounting());
    }

    public function test_the_shared_secret_needs_no_key_and_follows_accountings_switch(): void
    {
        config(['services.accounting' => [], 'services.packrs' => ['webhook_secret' => 'shared', 'new_vendors_url' => self::URL]]);
        $this->as(UserRole::Admin);
        $make = fn (int $n) => $this->postJson('/api/clients', ['name' => "Shop {$n}", 'mobile' => "980000003{$n}", 'email' => "s{$n}@example.com"])->assertCreated()->json('vendor_state');

        $this->mode = 'off';
        $this->assertNull($make(1));
        $this->getJson('/api/admin/connections')->assertJsonPath('new_vendors.connected', true)->assertJsonPath('new_vendors.on', false);
        Http::assertSent(fn (Sent $r) => $r->url() === self::URL.'/setup' && $r->hasHeader('Authorization', 'Bearer shared'));
        $this->assertNotContains(self::URL, $this->toAccounting());

        $this->mode = 'practice';
        $this->assertNull($make(2), 'What accounting said is kept for five minutes.');
        $this->travel(6)->minutes();
        $this->assertSame('incomplete', $make(3));

        // No answer for a while turns nothing off, and nobody waits for it on every page.
        $this->mode = '';
        $this->travel(6)->minutes();
        $this->assertSame('incomplete', $make(4));
        $asked = count($this->toAccounting());
        $make(5);
        $this->assertCount($asked, $this->toAccounting());

        config(['services.packrs.webhook_secret' => '']);
        $this->assertNull($make(6));
    }

    public function test_earned_and_hoped_for_are_kept_apart(): void
    {
        $this->as(UserRole::Admin);
        CodCashout::create(['packrs_id' => 'a1', 'cashout_date' => now()->toDateString(), 'commission' => 250, 'collection_amount' => 9000, 'cashout_amount' => 8750]);
        Client::withoutEvents(fn () => Client::create(['name' => 'Hill Top Honey', 'mobile' => '9800000024', 'email' => 'h@example.com', 'status' => 'Added',
            'onboarding_date' => now()->toDateString(), 'projected_sales' => 70000, 'expected_annual_revenue' => 100000, 'total_sale_value' => 500]));
        Lead::create(['name' => 'A', 'source' => 'instagram', 'status' => 'converted']);
        Lead::create(['name' => 'B', 'source' => 'instagram', 'status' => 'lost']);
        $this->getJson('/api/admin/reports/growth')->assertOk()
            ->assertJsonPath('earned.0.commission', 250)->assertJsonPath('hoped.expected', 170000)
            ->assertJsonPath('sources.0', ['source' => 'instagram', 'leads' => 2, 'vendors' => 1]);
    }

    private const KYC = ['full_name' => 'Asha Sample', 'father_name' => 'Father Sample', 'grandfather_name' => 'Grandfather Sample', 'gender' => 'female', 'nationality' => 'Nepal',
        'occupation' => 'Business', 'address' => 'Sample Road 1', 'current_address' => '', 'document_type' => 'citizenship', 'document_number' => 'MADE-UP-7', 'pan' => '600000021'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function type(Client $client, array $change = [])
    {
        return $this->post("/api/vendors/{$client->id}/kyc", $change + self::KYC + ['document' => UploadedFile::fake()->createWithContent('card.png', base64_decode(self::PNG))], ['Accept' => 'application/json']);
    }

    public function test_cod_days_and_bank_go_along_after_the_yes(): void
    {
        $sales = $this->as(UserRole::SalesMarketing);
        $id = $this->postJson('/api/vendors', self::SHOP + ['owner_middle_name' => 'Maya', 'other_phone' => '9800000022', 'postal_code' => '44700', 'cod_days' => ['Wednesday', 'Sunday'],
            'bank' => ['name' => 'Sample Bank', 'branch' => 'Lalitpur', 'holder' => 'Mint Leaf', 'number' => '000-MADE-UP-1']])
            ->assertCreated()->assertJsonPath('cod_days', ['Sunday', 'Wednesday'])->assertJsonPath('bank.number', '000-MADE-UP-1')->json('id');
        $this->assertStringNotContainsString('MADE-UP', (string) DB::table('vendor_details')->value('bank'), 'Kept encrypted.');
        $this->postJson('/api/vendors', ['mobile' => '9800000077', 'email' => 'x@example.com', 'cod_days' => ['Someday']] + self::SHOP)->assertStatus(422);

        // A list never holds the account, and neither does another salesperson's view.
        $this->assertStringNotContainsString('MADE-UP', $this->getJson('/api/vendors')->assertOk()->getContent());
        $this->as(UserRole::SalesMarketing);
        $this->getJson("/api/vendors/{$id}")->assertJsonPath('has_bank', true)->assertJsonPath('bank', null)->assertJsonPath('may_read', false);
        $this->patchJson("/api/vendors/{$id}", ['cod_days' => ['Friday'], 'bank' => ['number' => 'MINE']])->assertOk();
        $this->actingAs($sales, 'sanctum');
        $this->getJson("/api/vendors/{$id}")->assertJsonPath('bank.number', '000-MADE-UP-1')->assertJsonPath('cod_days', ['Friday']);

        $this->as(UserRole::Admin);
        $this->postJson("/api/admin/vendors/{$id}/approve")->assertOk();
        Http::assertSent(fn (Sent $r) => $r->url() === self::URL && $r['details'] === ['cod_days' => ['Friday'], 'bank' => ['name' => 'Sample Bank', 'branch' => 'Lalitpur', 'holder' => 'Mint Leaf', 'number' => '000-MADE-UP-1']]
            && $r['vendor']['middleName'] === 'Maya' && $r['vendor']['postalCode'] === '44700');
    }

    public function test_a_kyc_is_due_seven_days_after_adding_and_listed_when_late(): void
    {
        $this->travelTo('2026-12-27 06:00:00');
        $client = $this->asked();
        Client::withoutEvents(fn () => Client::create(['name' => 'An old one', 'mobile' => '9800000055', 'onboarding_date' => '2026-12-01', 'created_by' => $client->created_by]));
        $this->getJson('/api/vendors?show=kyc')->assertJsonCount(1, 'data')->assertJsonPath('data.0.kyc.due_on', '2027-01-03')->assertJsonPath('data.0.kyc.days_left', 7);
        $this->getJson('/api/vendors/path')->assertJson(['kyc' => 1, 'kyc_late' => 0, 'needs' => 1]);
        $client->update(['vendor_state' => 'practised']);
        $this->getJson('/api/vendors/path')->assertJson(['needs' => 0]);
        // Late starts at midnight in Kathmandu.
        $this->travelTo('2027-01-03 18:20:00');
        $this->getJson('/api/vendors/path')->assertJson(['kyc_late' => 1, 'needs' => 1]);
    }

    public function test_a_kyc_is_typed_checked_and_handed_on_after_its_vendor(): void
    {
        Storage::fake('local');
        $client = $this->asked();
        $this->actingAs($client->creator, 'sanctum');
        $this->type($client, ['document' => ''])->assertStatus(422)->assertJsonValidationErrors('document');
        $this->type($client, ['document' => UploadedFile::fake()->create('page.html', 1, 'text/html')])->assertStatus(422);
        $this->type($client)->assertOk()->assertJsonPath('kyc.state', 'to check')->assertJsonPath('kyc.typed.document_number', 'MADE-UP-7');
        $file = Storage::disk('local')->allFiles()[0];
        $this->assertStringNotContainsString('PNG', Storage::disk('local')->get($file), 'The picture is kept encrypted.');
        $this->assertSame(base64_decode(self::PNG), $this->get("/api/vendors/{$client->id}/kyc/document")->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());

        // Not for another salesperson, who can't check it either.
        $this->as(UserRole::SalesMarketing);
        $this->getJson("/api/vendors/{$client->id}/kyc/document")->assertForbidden();
        $this->getJson("/api/vendors/{$client->id}")->assertJsonPath('kyc.typed', null)->assertJsonPath('kyc.state', 'to check');
        $this->type($client)->assertForbidden();
        $this->postJson("/api/admin/vendors/{$client->id}/kyc/check")->assertForbidden();

        $this->as(UserRole::Admin);
        $this->postJson("/api/admin/vendors/{$client->id}/kyc/check")->assertOk()->assertJsonPath('kyc.state', 'checked')->assertJsonPath('kyc.sent', null);
        Http::assertNotSent(fn (Sent $r) => str_ends_with($r->url(), '/kyc'));

        // Its vendor's yes takes it along.
        $steps = ['accounting' => ['state' => 'made', 'note' => ''], 'dms' => ['state' => 'made', 'note' => '']];
        $this->says = [200, ['state' => 'done', 'kyc_state' => 'approved', 'steps' => $steps]];
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertOk()->assertJsonPath('kyc.sent', 'approved');
        Http::assertSent(fn (Sent $r) => $r->url() === self::URL."/client-{$client->id}/kyc" && $r->isMultipart() && str_contains($r->body(), 'Father Sample') && str_contains($r->body(), base64_decode(self::PNG))
            && str_contains($r->body(), '600000021') && ! str_contains($r->body(), 'current_address'));
        $this->says = [200, ['state' => 'done', 'kyc_state' => 'done', 'steps' => $steps + ['kyc' => ['state' => 'made', 'note' => '']]]];
        $this->artisan('crm:follow-new-vendors')->assertSuccessful();
        $this->getJson("/api/vendors/{$client->id}")->assertJsonPath('kyc.sent', 'done');
        $this->assertCount(1, Http::recorded(fn (Sent $r) => str_ends_with($r->url(), '/kyc')));
        $this->getJson('/api/vendors/path')->assertJson(['kyc' => 0]);
        $this->type($client)->assertStatus(409);

        $client->delete();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_kyc_that_is_not_right_goes_back_and_one_the_dms_refuses_is_corrected(): void
    {
        Storage::fake('local');
        $client = $this->asked();
        $this->type($client)->assertOk();
        $this->postJson("/api/admin/vendors/{$client->id}/kyc/back", ['why' => 'The photo is dark.'])->assertOk()->assertJsonPath('kyc.state', 'back')->assertJsonPath('kyc.note', 'The photo is dark.');
        // Without a new picture the one that is there stays.
        $this->actingAs($client->creator, 'sanctum');
        $this->post("/api/vendors/{$client->id}/kyc", ['father_name' => 'Corrected Sample'] + self::KYC, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('kyc.state', 'to check')->assertJsonPath('kyc.note', null);
        $this->as(UserRole::Admin);
        $this->postJson("/api/admin/vendors/{$client->id}/kyc/check")->assertOk();
        $steps = ['accounting' => ['state' => 'made', 'note' => ''], 'dms' => ['state' => 'made', 'note' => ''], 'kyc' => ['state' => 'needs a person', 'note' => 'The DMS said no.']];
        $this->says = [200, ['state' => 'done', 'kyc_state' => 'needs a person', 'steps' => $steps]];
        $this->postJson("/api/admin/vendors/{$client->id}/approve")->assertJsonPath('kyc.sent', 'needs a person');
        $this->getJson('/api/vendors?show=kyc')->assertJsonCount(1, 'data');
        $this->getJson('/api/vendors/path')->assertJson(['needs' => 1]);
        $this->type($client)->assertOk();
        $this->says[1]['kyc_state'] = 'approved';
        $this->postJson("/api/admin/vendors/{$client->id}/kyc/check")->assertJsonPath('kyc.sent', 'approved');
        $this->assertCount(2, Http::recorded(fn (Sent $r) => str_ends_with($r->url(), '/kyc')));
    }
}
