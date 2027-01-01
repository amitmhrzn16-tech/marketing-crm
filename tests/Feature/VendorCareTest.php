<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Message;
use App\Models\User;
use App\Models\VendorCare;
use App\Models\VendorFigure;
use App\Models\VendorProblem;
use App\Support\ProblemWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Vendors' parcels and COD from accounting, and the problems in their chats. Every shop and message is made up. */
class VendorCareTest extends TestCase
{
    use RefreshDatabase;

    private array $figures;

    /** @var array<string, array> WhatChimp's answer by number; anything else has no chat */
    private array $chats = [];

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.accounting.vendors_url' => 'https://accounts.test/api/marketing/vendors', 'services.accounting.api_token' => 'sample-key', 'services.whatchimp.api_key' => 'sample']);
        $line = ['last_parcel_on' => now()->toDateString(), 'parcels' => 40, 'cancelled' => 3, 'on_the_way' => 6, 'late' => 2, 'cod_paid' => 50000, 'cod_on_the_way' => 9000, 'cod_delivered' => 15000, 'charges_due' => 1500];
        $this->figures = ['read_at' => now()->toIso8601String(), 'from' => now()->subDays(30)->toDateString(), 'to' => now()->toDateString(), 'problem' => null, 'vendors' => [
            ['name' => 'Mint Leaf', 'phone' => '9800000021'] + $line,
            ['name' => 'Quiet Books', 'phone' => null, 'last_parcel_on' => now()->subDays(20)->toDateString(), 'late' => 0, 'cod_delivered' => 200, 'charges_due' => 900, 'parcels' => 3] + $line,
            ['name' => 'Not Here Yet', 'phone' => '9800000077', 'late' => 0] + $line,
        ]];
        Http::fake(fn (Sent $r) => match (true) {
            str_starts_with($r->url(), 'https://accounts.test/api/marketing/vendor-figures') => Http::response($this->status === 200 ? $this->figures : ['message' => 'x'], $this->status),
            str_contains($r->url(), 'get/conversation') => Http::response($this->chats[$r['phone_number'] ?? ''] ?? ['status' => '0', 'message' => 'Subscriber not found']),
            default => Http::response([]),
        });
    }

    private function as(UserRole $role): User
    {
        $this->actingAs($u = User::create(['name' => $role->value, 'email' => $role->value.'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]), 'sanctum');

        return $u;
    }

    private function client(string $name, string $mobile): Client
    {
        return Client::withoutEvents(fn () => tap(new Client(['name' => $name, 'mobile' => $mobile, 'email' => md5($name).'@example.test', 'status' => 'Added', 'onboarding_date' => now()]), fn ($c) => $c->forceFill(['phone_normalized' => $mobile])->save()));
    }

    private function says(Client $c, string $body, int $daysAgo = 0): void
    {
        Message::create(['client_id' => $c->id, 'channel' => 'whatsapp', 'direction' => 'in', 'body' => $body, 'status' => 'received', 'sent_at' => now()->subDays($daysAgo)]);
    }

    public function test_opening_the_page_asks_again_but_not_every_time_and_never_while_it_is_off(): void
    {
        $this->as(UserRole::Admin);
        $this->getJson('/api/vendor-care')->assertOk();
        Http::assertNothingSent();

        VendorCare::row()->update(['figures_on' => true]);
        $this->getJson('/api/vendor-care')->assertOk();
        $this->getJson('/api/admin/vendor-care')->assertOk();
        Http::assertSentCount(2); // the figures, and when each vendor last sent
        $this->assertSame(3, VendorFigure::count());
        $this->travel(11)->minutes();
        $this->getJson('/api/vendor-care')->assertOk();
        Http::assertSentCount(4);
    }

    public function test_without_a_key_of_its_own_it_uses_the_secret_of_the_cash_outs_and_only_at_accountings_address(): void
    {
        config(['services.accounting.vendors_url' => 'https://elsewhere.test/api/marketing/vendors', 'services.accounting.api_token' => '', 'services.packrs.webhook_secret' => 'shared-already',
            'services.packrs.figures_url' => 'https://accounts.test/api/marketing/vendor-figures']);
        $this->as(UserRole::Admin);
        $this->patchJson('/api/admin/vendor-care', ['figures_on' => true])->assertOk()->assertJsonPath('figures_problem', null);
        $this->assertSame(3, VendorFigure::count());
        Http::assertSent(fn (Sent $r) => $r->hasHeader('Authorization', 'Bearer shared-already'));
        Http::assertNotSent(fn (Sent $r) => str_contains($r->url(), 'elsewhere.test'));

        config(['services.packrs.webhook_secret' => '']);
        $this->artisan('crm:read-vendor-care');
        $this->getJson('/api/admin/vendor-care')->assertJsonPath('figures_problem', "Accounting's address or key is not set on the server.");
    }

    public function test_nothing_is_read_until_an_admin_switches_it_on(): void
    {
        $this->artisan('crm:read-vendor-care')->assertSuccessful();
        Http::assertNothingSent();

        $this->as(UserRole::SalesMarketing);
        $this->patchJson('/api/admin/vendor-care', ['figures_on' => true])->assertForbidden();
        $this->as(UserRole::ContentCreator);
        $this->getJson('/api/vendor-care')->assertForbidden();
    }

    public function test_every_vendor_comes_from_accounting_and_is_matched_by_number_or_by_its_only_name(): void
    {
        $mint = $this->client('Mint Leaf Skincare', '9800000021');
        $books = $this->client('quiet  books', '9800000022');
        $this->as(UserRole::Admin);
        $this->patchJson('/api/admin/vendor-care', ['figures_on' => true])->assertOk()->assertJsonPath('figures_problem', null);

        $this->assertSame([$mint->id, $books->id, null], VendorFigure::orderBy('id')->pluck('client_id')->all());
        $r = $this->getJson('/api/vendor-care')->assertOk()->assertJsonPath('total', 3)->assertJsonPath('counts.quiet', 1)->assertJsonPath('counts.late', 1)
            ->assertJsonPath('data.0.name', 'Mint Leaf')->assertJsonPath('data.0.figures.cod_to_pay', 13500);
        // Quiet Books owes charges. That doesn't make what is owed to others less.
        $this->assertEquals(27000, $r->json('totals.cod_to_pay'));
        $this->getJson('/api/vendor-care?q=books')->assertJsonPath('total', 1);
        $this->getJson("/api/vendor-care/{$mint->id}")->assertJsonPath('figures.parcels', 40);

        array_pop($this->figures['vendors']);
        $this->artisan('crm:read-vendor-care');
        $this->getJson('/api/vendor-care')->assertJsonPath('total', 2);
    }

    public function test_sales_see_cod_only_when_an_admin_opens_it(): void
    {
        VendorCare::row()->update(['figures_on' => true]);
        $this->artisan('crm:read-vendor-care');
        $this->as(UserRole::SalesMarketing);
        $r = $this->getJson('/api/vendor-care')->assertOk()->assertJsonPath('sees_cod', false)->assertJsonPath('data.0.figures.parcels', 40)->assertJsonPath('totals.cod_to_pay', 0)->assertJsonPath('counts.cod', 0);
        $this->assertStringNotContainsString('50000', $r->getContent());
        $this->assertStringNotContainsString('cod_paid', $r->getContent());

        VendorCare::row()->update(['sales_see_cod' => true]);
        $this->getJson('/api/vendor-care')->assertJsonPath('data.0.figures.cod_paid', 50000);
    }

    public function test_when_accounting_fails_the_last_figures_stay_and_the_reason_is_said(): void
    {
        VendorCare::row()->update(['figures_on' => true]);
        $this->artisan('crm:read-vendor-care');
        $this->status = 404;
        $this->artisan('crm:read-vendor-care')->assertSuccessful();
        $this->assertSame(3, VendorFigure::count());
        $this->assertStringContainsString("doesn't offer", VendorCare::row()->figures_problem);

        $this->status = 200;
        $this->figures = ['read_at' => null, 'problem' => null, 'vendors' => []];
        $this->artisan('crm:read-vendor-care');
        $this->assertSame(3, VendorFigure::count());
        $this->assertStringContainsString('first time', VendorCare::row()->figures_problem);
    }

    public function test_a_chat_is_copied_once_and_its_problem_shows_until_somebody_settles_it(): void
    {
        $c = $this->client('Mint Leaf', '9800000021');
        $this->chats['9800000021'] = ['status' => '1', 'data' => [
            ['id' => 'a1', 'message' => 'Dai COD ko paisa ajhai aayena', 'direction' => 'in', 'created_at' => now()->subHour()->toDateTimeString()],
            ['id' => 'a2', 'message' => 'We are checking the payment, not late', 'direction' => 'out', 'created_at' => now()->toDateTimeString()],
            ['id' => 'a3', 'message' => 'Ramesh, Baneshwor, cod 1500', 'direction' => 'in', 'created_at' => now()->subDays(90)->getTimestamp()],
        ]];
        VendorCare::row()->update(['chats_on' => true]);
        $this->artisan('crm:read-vendor-care');
        $this->travel(7)->hours();
        $this->artisan('crm:read-vendor-care');

        $this->assertSame(3, Message::count());
        $this->assertSame(['cod'], VendorProblem::pluck('kind')->all());
        $this->as(UserRole::SalesMarketing);
        $r = $this->getJson('/api/vendor-care?show=problems')->assertJsonPath('total', 1)->assertJsonPath('data.0.problems.0.kind', 'cod');
        $this->assertStringNotContainsString('paisa', $r->getContent());

        $this->postJson('/api/vendor-care/settle', ['kind' => 'cod', 'client_id' => $c->id])->assertOk()->assertJsonPath('problems', []);
        $this->getJson('/api/vendor-care?show=problems')->assertJsonPath('total', 0);
        $this->artisan('crm:read-vendor-care');
        $this->assertSame(1, VendorProblem::count());
    }

    public function test_chats_already_here_are_read_without_whatchimp_and_old_ones_are_left(): void
    {
        config(['services.whatchimp.api_key' => '']);
        $c = $this->client('Mint Leaf', '9800000021');
        $this->says($c, 'where is my parcel?');
        $this->says($c, 'the box was damaged', 45);
        VendorCare::row()->update(['chats_on' => true]);
        $this->artisan('crm:read-vendor-care');
        $this->assertSame(['where'], VendorProblem::pluck('kind')->all());
        $this->assertStringContainsString('no key', VendorCare::row()->chats_problem);
    }

    public function test_a_problem_from_a_group_shows_under_its_vendor_client_or_not_and_stays_settled(): void
    {
        $mint = $this->client('Mint Leaf', '9800000021');
        $g = ['kind' => 'cod', 'times' => 2, 'said_at' => now()->subHours(3)->toIso8601String(), 'parcels' => ['OZLDI9MH', 'not one']];
        $this->figures['groups'] = ['read_at' => now()->toIso8601String(), 'groups_without_a_vendor' => ['Some group'], 'list' => [
            ['id' => 'a', 'vendor' => 'Mint Leaf'] + $g, ['id' => 'b', 'vendor' => 'Not Here Yet', 'kind' => 'pickup'] + $g, ['id' => 'c', 'vendor' => 'Left Long Ago'] + $g, ['id' => 'd', 'vendor' => 'Mint Leaf', 'kind' => 'pay me'] + $g,
        ]];
        VendorCare::row()->update(['figures_on' => true]);
        $this->artisan('crm:read-vendor-care');
        $this->assertSame(0, VendorProblem::count());
        Http::assertNotSent(fn (Sent $r) => str_contains($r->url(), 'problems='));

        VendorCare::row()->update(['chats_on' => true]);
        $this->says($mint, 'payment not received');
        $this->artisan('crm:read-vendor-care');
        $this->artisan('crm:read-vendor-care');
        $this->as(UserRole::Admin);
        $r = $this->getJson('/api/vendor-care?show=problems')->assertJsonPath('total', 3)->assertJsonPath('state.groups_without_a_vendor', ['Some group']);
        $rows = collect($r->json('data'))->keyBy('name');
        $this->assertSame([3, ['OZLDI9MH']], [$rows['Mint Leaf']['problems'][0]['times'], $rows['Mint Leaf']['problems'][0]['parcels']]);
        $this->assertNull($rows['Left Long Ago']['figures']);
        $this->getJson("/api/vendor-care/{$mint->id}")->assertJsonPath('problems.0.times', 3);

        $this->postJson('/api/vendor-care/settle', ['kind' => 'cod', 'client_id' => $mint->id, 'vendor' => 'Mint Leaf'])->assertJsonPath('problems', []);
        $this->postJson('/api/vendor-care/settle', ['kind' => 'pickup', 'vendor' => 'Not Here Yet'])->assertOk();
        $this->artisan('crm:read-vendor-care');
        $this->getJson('/api/vendor-care?show=problems')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Left Long Ago');
    }

    #[DataProvider('messages')]
    public function test_the_words_are_read_right(string $message, array $kinds): void
    {
        $this->assertSame($kinds, ProblemWords::in($message));
    }

    public static function messages(): array
    {
        return [
            'late payment' => ['Payment still not received', ['cod']],
            'late payment, Nepali letters' => ['हाम्रो पैसा कहिले आउँछ?', ['cod']],
            'typed Nepali' => ['cod ko paisa kahile halnu huncha', ['cod']],
            'pickup' => ['pickup garna koi aayena aaja', ['pickup']],
            'where' => ['yo parcel kaha pugyo?', ['where']],
            'lost' => ['Parcel harayo bhancha customer le', ['damage']],
            'wrong address' => ['Address galat bhayo, change garidinu', ['wrong']],
            'return' => ['yo order cancel garidinu na', ['return']],
            'complaint alone' => ['there is a problem with your rider', ['complaint']],
            'an order' => ["Sita Sample\n9800000033\nBaneshwor\ncod 1500", []],
            'an order with a note' => ['1 parcel, cod 2200, Lalitpur, call before delivery', []],
            'an order number' => ['order no 5512, cod 900', []],
            'thanks' => ['ok thank you dai', []],
            'pickup asked for' => ['aaja 5 ota pickup cha', []],
            'inside another word' => ['nothing codex noon', []],
            'empty' => ['', []],
        ];
    }
}
