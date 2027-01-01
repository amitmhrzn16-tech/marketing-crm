<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Vendors that stopped or fell, and the rebate amounts shared with accounting. Every shop is made up. */
class VendorActivityTest extends TestCase
{
    use RefreshDatabase;

    private array $activity;

    private array $book;

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00');
        config(['services.accounting.vendors_url' => 'https://accounts.test/api/marketing/vendors', 'services.accounting.api_token' => 'sample-key']);
        $v = fn (string $name, int $daysAgo, int $week, int $month, int $before, int $ever, ?string $phone = null) => ['name' => $name, 'phone' => $phone, 'last_parcel_on' => now()->subDays($daysAgo)->toDateString(),
            'week' => $week, 'month' => $month, 'before' => $before, 'ever' => $ever, 'charges_ever' => $ever * 100.0];
        $this->activity = ['read_at' => now()->subHour()->toIso8601String(), 'live_at' => now()->toIso8601String(), 'to' => now()->toDateString(), 'problem' => null, 'vendors' => [
            $v('Old Giant', 400, 0, 0, 0, 9000, '9800000021'), $v('Left in Spring', 200, 0, 0, 0, 700), $v('Just Left', 30, 0, 0, 40, 90),
            $v('Falling Shop', 1, 2, 12, 60, 500), $v('Tiny Shop', 2, 1, 4, 5, 60), $v('Steady Shop', 0, 24, 100, 104, 900), $v('Slow Week', 1, 2, 90, 100, 900),
            $v('Growing Shop', 0, 30, 130, 50, 400), $v('Brand New', 0, 5, 9, 0, 9), $v('=Sum Shop', 0, 24, 100, 100, 300),
        ]];
        $this->book = ['on' => true, 'setting' => ['unit' => 'parcel', 'steps' => [['from' => 1000, 'rate' => 10]], 'version' => 3], 'month' => '2026-11', 'rows' => [], 'changes' => []];
        Http::fake(fn (Sent $r) => match (true) {
            $this->status !== 200 => Http::response($this->status === 409 ? $this->book + ['message' => 'Somebody changed it first.'] : ['message' => 'x'], $this->status),
            str_starts_with($r->url(), 'https://accounts.test/api/marketing/vendor-activity') => Http::response($this->activity),
            str_starts_with($r->url(), 'https://accounts.test/api/marketing/rebates') => Http::response($this->book),
            default => Http::response(['vendors' => []]),
        });
    }

    private function as(UserRole $role): void
    {
        $this->actingAs(User::create(['name' => 'Sample '.$role->value, 'email' => $role->value.'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]), 'sanctum');
    }

    private function read(): void
    {
        VendorCare::row()->update(['figures_on' => true]);
        $this->artisan('crm:read-vendor-care');
    }

    private function names(string $query): array
    {
        return array_column($this->getJson("/api/vendor-activity?{$query}")->assertOk()->json('data'), 'name');
    }

    public function test_every_vendor_lands_in_one_group_and_the_biggest_loss_comes_first(): void
    {
        $client = Client::withoutEvents(fn () => tap(new Client(['name' => 'Old Giant Store', 'mobile' => '9800000021', 'email' => 'a@example.test', 'status' => 'Added', 'onboarding_date' => now()]), fn ($c) => $c->forceFill(['phone_normalized' => '9800000021'])->save()));
        $this->read();
        $this->as(UserRole::Admin);
        $all = $this->getJson('/api/vendor-activity')->assertOk();
        $this->assertSame(['' => 10, 'slow' => 2, 'stopped' => 3, 'falling' => 1, 'low' => 1, 'steady' => 3, 'growing' => 1, 'new' => 1, 'never' => 0], $all->json('counts'));
        $this->assertSame(['3' => 1, '6' => 0, '12' => 1, 'more' => 1], $all->json('since'));
        $this->assertSame(['Old Giant', 'Left in Spring', 'Just Left'], $this->names('show=stopped'));
        $this->assertSame(['Just Left', 'Left in Spring', 'Old Giant'], $this->names('show=stopped&order=recent'));
        $this->assertSame(['Left in Spring'], $this->names('show=stopped&since=12'));
        $this->assertSame(['Falling Shop', 'Slow Week'], $this->names('show=slow'));
        $this->assertSame(['Old Giant'], $this->names('q=giant'));
        $falling = $this->getJson('/api/vendor-activity?show=falling')->json('data.0');
        $this->assertSame([-80, 1, 12, 60], [$falling['change'], $falling['days'], $falling['month'], $falling['before']]);
        $this->assertSame($client->id, $this->getJson('/api/vendor-activity?show=stopped')->json('data.0.client_id'));
    }

    public function test_a_reading_that_fails_or_is_still_empty_keeps_the_vendors_and_nobody_looks_idle_for_it(): void
    {
        $this->read();
        $this->status = 500;
        $this->travel(40)->days();
        $this->artisan('crm:read-vendor-care');
        $this->as(UserRole::Admin);
        $r = $this->getJson('/api/vendor-activity')->assertOk()->assertJsonPath('state.to', '2026-12-20')->assertJsonPath('counts.stopped', 3);
        $this->assertStringContainsString('500', $r->json('state.problem'));

        $this->status = 200;
        $this->activity = ['read_at' => null, 'live_at' => null, 'to' => null, 'problem' => null, 'vendors' => []];
        $this->artisan('crm:read-vendor-care');
        $this->assertSame(10, VendorActivity::count());
    }

    public function test_the_limits_are_an_admins_and_move_vendors_at_once(): void
    {
        $this->read();
        $this->as(UserRole::SalesMarketing);
        $this->patchJson('/api/admin/vendor-activity', ['stopped_after' => 60])->assertForbidden();
        $this->as(UserRole::Admin);
        $this->patchJson('/api/admin/vendor-activity', ['stopped_after' => 3])->assertUnprocessable();
        $this->patchJson('/api/admin/vendor-activity', ['stopped_after' => 60, 'low_under' => 95, 'falling_by' => 90])->assertOk()
            ->assertJsonPath('counts.stopped', 2)->assertJsonPath('counts.falling', 1)->assertJsonPath('counts.low', 3);
    }

    public function test_sales_sees_the_vendors_without_the_money_and_a_name_cannot_run_in_a_sheet(): void
    {
        $this->read();
        $this->as(UserRole::SalesMarketing);
        $this->assertArrayNotHasKey('charges_ever', $this->getJson('/api/vendor-activity')->assertOk()->json('data.0'));
        $this->getJson('/api/vendor-activity/summary')->assertOk()->assertJsonCount(3, 'stopped')->assertJsonMissingPath('stopped.0.charges_ever');
        $sheet = $this->get('/api/vendor-activity/download')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('charges', $sheet);
        $this->assertStringContainsString("\"'=Sum Shop\"", $sheet);
        $this->as(UserRole::Admin);
        $this->assertStringContainsString('900000', $this->get('/api/vendor-activity/download')->streamedContent());
        $this->as(UserRole::ContentCreator);
        $this->getJson('/api/vendor-activity')->assertForbidden();
    }

    public function test_an_amount_set_here_goes_to_accounting_with_who_set_it(): void
    {
        $this->as(UserRole::Admin);
        $this->getJson('/api/admin/rebates')->assertOk()->assertJsonPath('setting.version', 3)->assertJsonPath('problem', null);
        $this->putJson('/api/admin/rebates/amounts?month=2026-11', ['version' => 3, 'unit' => 'parcel', 'steps' => [['from' => 500, 'inside' => 5, 'branch' => 10, 'home' => 20]]])->assertOk();
        Http::assertSent(fn (Sent $r) => $r->method() === 'PUT' && $r->url() === 'https://accounts.test/api/marketing/rebates/amounts?month=2026-11'
            && $r['by'] === 'Sample admin' && $r['steps'] === [['from' => 500, 'inside' => 5, 'branch' => 10, 'home' => 20]] && $r->hasHeader('Authorization', 'Bearer sample-key'));
        $this->putJson('/api/admin/rebates/vendor', ['version' => 3, 'vendor' => 'Mint Leaf', 'own' => null])->assertOk();
        Http::assertSent(fn (Sent $r) => $r->method() === 'PUT' && $r->url() === 'https://accounts.test/api/marketing/rebates/vendor' && $r['vendor'] === 'Mint Leaf' && array_key_exists('own', $r->data()) && $r['own'] === null);
        $own = ['unit' => 'parcel', 'steps' => [['from' => 300, 'inside' => 5, 'branch' => 0, 'home' => 7.5], ['from' => 900, 'inside' => 6, 'branch' => 1, 'home' => 8]]];
        $this->putJson('/api/admin/rebates/vendor', ['version' => 3, 'vendor' => 'Mint Leaf', 'own' => $own])->assertOk();
        Http::assertSent(fn (Sent $r) => $r->url() === 'https://accounts.test/api/marketing/rebates/vendor' && $r['own'] == $own);
        $this->putJson('/api/admin/rebates/vendor', ['version' => 3, 'vendor' => 'Mint Leaf', 'own' => ['unit' => 'parcel', 'steps' => [['from' => 1, 'inside' => 5]]]])->assertStatus(422);
        $this->putJson('/api/admin/rebates/vendors', ['version' => 3, 'vendors' => ['Mint Leaf'], 'on' => true])->assertOk();
        Http::assertSent(fn (Sent $r) => $r->url() === 'https://accounts.test/api/marketing/rebates/vendors' && $r['vendors'] === ['Mint Leaf'] && $r['on'] === true && $r['by'] === 'Sample admin');
    }

    public function test_when_accounting_was_changed_first_its_amounts_come_back_and_when_it_is_down_the_last_ones_show(): void
    {
        $this->as(UserRole::Admin);
        $this->getJson('/api/admin/rebates')->assertOk();
        $body = ['version' => 2, 'unit' => 'parcel', 'steps' => []];
        $this->status = 409;
        $this->putJson('/api/admin/rebates/amounts', $body)->assertStatus(409)->assertJsonPath('setting.version', 3)->assertJsonPath('message', 'Somebody changed it first.');
        $this->status = 503;
        $this->putJson('/api/admin/rebates/amounts', $body)->assertStatus(502)->assertJsonMissingPath('setting');
        $down = $this->getJson('/api/admin/rebates')->assertOk()->assertJsonPath('setting.version', 3);
        $this->assertNotNull($down->json('old_since'));
        $this->assertNotNull($down->json('problem'));
    }

    public function test_rebates_are_for_admins_only(): void
    {
        $this->as(UserRole::SalesMarketing);
        $this->getJson('/api/admin/rebates')->assertForbidden();
        $this->putJson('/api/admin/rebates/amounts', ['version' => 3, 'unit' => 'parcel', 'steps' => []])->assertForbidden();
        $this->putJson('/api/admin/rebates/vendors', ['version' => 3, 'vendors' => ['Mint Leaf'], 'on' => true])->assertForbidden();
        Http::assertNothingSent();
    }
}
