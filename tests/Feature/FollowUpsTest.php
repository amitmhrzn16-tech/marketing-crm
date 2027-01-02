<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ContactStop;
use App\Models\FollowUp;
use App\Models\FollowUpSetting;
use App\Models\User;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorConsent;
use App\Support\FollowUpPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Follow-ups to vendors that stopped or send less. Every shop is made up, and accounting is a fake. */
class FollowUpsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://accounts.test/api/marketing/follow-ups';

    private array $setup = ['mode' => 'live', 'problems' => [], 'words' => ['packrs_vendor_back' => 'Namaste {{1}}'], 'templates' => [], 'stopped' => []];

    /** @var list<array> what accounting was asked to send */
    private array $sent = [];

    private array $answer = ['status' => 'sent', 'note' => null];

    private array $results = [];

    private int $status = 200;

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        // Noon in Nepal.
        $this->travelTo('2027-01-04 06:15');
        config(['services.accounting.vendors_url' => 'https://accounts.test/api/marketing/vendors', 'services.accounting.api_token' => 'sample-key']);
        Http::preventStrayRequests();
        Http::fake(function (Sent $r) {
            if ($r->method() === 'POST' && $r->url() === self::URL) {
                $this->sent[] = $r->data();
            }

            return match (true) {
                $this->down => throw new \Illuminate\Http\Client\ConnectionException('down'),
                $this->status !== 200 => Http::response(['message' => 'x'], $this->status),
                $r->url() === self::URL.'/results' => Http::response(['results' => (object) $this->results]),
                $r->method() === 'POST' => Http::response($this->answer),
                default => Http::response($this->setup),
            };
        });
        $this->vendor('Gone Shop', 'stopped', '9800000001');
        $this->vendor('Less Shop', 'falling', '9800000002');
        $this->vendor('Happy Shop', 'steady', '9800000003');
        VendorCare::row()->update(['activity_to' => '2027-01-04', 'activity_read_at' => now()]);
    }

    private function vendor(string $name, string $kind, ?string $phone, array $more = []): void
    {
        VendorActivity::create($more + ['name_key' => mb_strtolower($name), 'name' => $name, 'phone' => $phone, 'charges_ever' => 50000] + match ($kind) {
            'stopped' => ['last_parcel_on' => '2026-11-25', 'week' => 0, 'month' => 0, 'before' => 30, 'ever' => 400],
            'falling' => ['last_parcel_on' => '2027-01-03', 'week' => 2, 'month' => 20, 'before' => 60, 'ever' => 500],
            default => ['last_parcel_on' => '2027-01-04', 'week' => 20, 'month' => 80, 'before' => 80, 'ever' => 900],
        });
    }

    private function agree(string ...$names): void
    {
        foreach ($names as $n) {
            VendorConsent::create(['name_key' => mb_strtolower($n), 'name' => $n, 'how' => 'phone', 'agreed_on' => '2027-01-02']);
        }
    }

    private function on(string $mode, array $more = []): void
    {
        FollowUpSetting::row()->update($more + ['mode' => $mode, 'month_limit' => 1000]);
    }

    private function run1(): void
    {
        $this->artisan('crm:follow-up-vendors')->assertSuccessful();
    }

    private function as(UserRole $role): User
    {
        $this->actingAs($u = User::create(['name' => 'Sample '.$role->value, 'email' => $role->value.'@example.test', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]), 'sanctum');

        return $u;
    }

    private function states(): array
    {
        return collect($this->getJson('/api/follow-ups')->assertOk()->json('data'))->pluck('state', 'name')->all();
    }

    public function test_off_asks_nobody_anything_and_practice_sends_nothing(): void
    {
        $this->agree('Gone Shop', 'Less Shop');
        $this->run1();
        Http::assertNothingSent();
        $this->assertSame(0, FollowUp::count());

        $this->on('practice');
        $this->run1();
        $this->run1();
        $this->assertSame([], $this->sent);
        $this->assertSame([['Gone Shop', 'packrs_vendor_back', 1], ['Less Shop', 'packrs_vendor_less', 1]],
            FollowUp::orderBy('name')->get()->map(fn ($f) => [$f->name, $f->template, $f->step])->all());
        $this->assertSame(['practice'], FollowUp::pluck('status')->unique()->all());
    }

    public function test_only_a_vendor_that_agreed_is_written_and_accounting_gets_a_name_and_no_number(): void
    {
        $this->agree('Gone Shop');
        $this->on('live');
        $this->run1();
        $this->run1();
        $this->assertCount(1, $this->sent);
        $f = FollowUp::sole();
        $this->assertSame(['ref' => $f->ref, 'vendor' => 'Gone Shop', 'template' => 'packrs_vendor_back', 'agreed_on' => '2027-01-02', 'agreed_how' => 'phone'], $this->sent[0]);
        $this->assertSame(['sent', 11.0], [$f->status, $f->cost]);
        Http::assertSent(fn (Sent $r) => $r->hasHeader('Authorization', 'Bearer sample-key'));
    }

    public function test_stop_wins_wherever_it_was_said(): void
    {
        $this->agree('Gone Shop', 'Less Shop');
        $this->vendor('Third Shop', 'stopped', '9800000009');
        $this->agree('Third Shop');
        $this->setup['stopped'] = ['GONE  shop (Head Office)'];
        ContactStop::create(['phone' => '9800000002', 'how' => 'Wrote STOP', 'created_at' => now()]);
        $this->as(UserRole::SalesMarketing);
        $this->postJson('/api/follow-ups/stop', ['vendor' => 'Third Shop'])->assertOk();
        $this->on('live');
        $this->run1();
        $this->assertSame([], $this->sent);
        $this->assertSame(['stop'], array_values(array_unique($this->states())));
        // And the Lead agent has to hold to it too.
        $this->assertTrue(ContactStop::where('phone', '9800000009')->exists());
    }

    public function test_a_round_has_its_days_and_then_leaves_the_vendor_alone(): void
    {
        $this->agree('Gone Shop');
        $this->on('live');
        $got = [];
        for ($day = 0; $day < 95; $day++) {
            VendorCare::row()->update(['activity_read_at' => now()]);
            $n = count($this->sent);
            $this->run1();
            if (count($this->sent) > $n) {
                $got[$day] = end($this->sent)['template'];
            }
            $this->travel(1)->days();
        }
        $this->assertSame([0 => 'packrs_vendor_back', 7 => 'packrs_vendor_back', 21 => 'packrs_vendor_last', 90 => 'packrs_vendor_back'], $got);
    }

    public function test_a_vendor_that_sends_again_hears_no_more_and_counts_as_back(): void
    {
        $this->agree('Gone Shop', 'Less Shop');
        $this->on('live');
        $this->run1();
        $this->assertCount(2, $this->sent);
        $this->travel(11)->days();
        VendorCare::row()->update(['activity_to' => '2027-01-15', 'activity_read_at' => now()]);
        VendorActivity::where('name', 'Gone Shop')->update(['last_parcel_on' => '2027-01-14', 'month' => 12, 'before' => 0]);
        VendorActivity::where('name', 'Less Shop')->update(['last_parcel_on' => '2027-01-14', 'month' => 23]);
        $this->run1();
        // The second only to the one still low: three more parcels are not a fifth more.
        $this->assertSame(['Less Shop'], array_column(array_slice($this->sent, 2), 'vendor'));
        $this->assertSame('2027-01-14', FollowUp::where('name', 'Gone Shop')->sole()->came_back_on->toDateString());
        $this->assertSame(0, FollowUp::where('name', 'Less Shop')->whereNotNull('came_back_on')->count());
        $this->as(UserRole::Admin);
        $c = $this->getJson('/api/follow-ups')->json('costs');
        $this->assertEquals([33, 2, 1, 16.5, 33], [$c['messages'], $c['vendors'], $c['came_back'], $c['each_followed'], $c['each_back']]);
        $this->assertNull($c['staff']);
    }

    public function test_the_days_limit_and_the_months_money_hold(): void
    {
        foreach (range(1, 6) as $i) {
            $this->vendor("Shop {$i}", 'stopped', "981000000{$i}");
            $this->agree("Shop {$i}");
        }
        $this->on('live', ['day_limit' => 2]);
        $this->run1();
        $this->run1();
        $this->assertCount(2, $this->sent);
        $this->on('live', ['day_limit' => 100, 'month_limit' => 45]);
        $this->run1();
        $this->assertCount(4, $this->sent);
        $this->run1();
        $this->assertCount(4, $this->sent);
    }

    public static function closed(): array
    {
        return ['early' => ['2027-01-04 03:00', [], 'live'], 'late' => ['2027-01-04 12:20', [], 'live'], 'accounting on Practice' => [null, ['mode' => 'practice'], 'live'],
            'not approved' => [null, ['problems' => ['WhatsApp has not approved it.']], 'live']];
    }

    #[DataProvider('closed')]
    public function test_nothing_goes_at_night_or_while_accounting_is_not_ready(?string $at, array $setup, string $mode): void
    {
        $this->agree('Gone Shop');
        $this->on($mode);
        $at && $this->travelTo($at);
        VendorCare::row()->update(['activity_read_at' => now()]);
        $this->setup = $setup + $this->setup;
        $this->run1();
        $this->assertSame([], $this->sent);
        $this->assertSame(0, FollowUp::count());
        if ($at === null) {
            $this->assertNotNull(FollowUpSetting::row()->problem);
        }
    }

    public function test_old_parcel_figures_make_nobody_look_gone(): void
    {
        $this->agree('Gone Shop');
        $this->on('live');
        VendorCare::row()->update(['activity_read_at' => now()->subHours(40)]);
        $this->run1();
        $this->assertSame([], $this->sent);
        $this->assertStringContainsString('not read', FollowUpSetting::row()->problem);
    }

    public function test_an_answer_that_never_came_is_not_sent_again(): void
    {
        $this->agree('Gone Shop', 'Less Shop');
        $this->on('live');
        FollowUpSetting::row()->update(['setup' => $this->setup, 'setup_at' => now()]);
        $this->down = true;
        $this->run1();
        $f = FollowUp::sole();
        $this->assertSame('asked', $f->status);

        // It did go: accounting says so by the ref.
        $this->down = false;
        $this->results = [$f->ref => ['status' => 'delivered', 'note' => null]];
        $this->travel(30)->minutes();
        $this->run1();
        $this->assertSame('delivered', $f->refresh()->status);
        $this->assertSame(1, array_count_values(array_column($this->sent, 'vendor'))[$f->name]);
    }

    public function test_one_accounting_never_got_costs_nothing_and_one_refused_says_why(): void
    {
        $this->agree('Gone Shop');
        $this->on('live');
        FollowUp::create(['ref' => '11111111-1111-4111-8111-111111111111', 'name_key' => 'x', 'name' => 'X', 'reason' => 'stopped', 'step' => 1, 'round' => '2027-01-04', 'template' => 't', 'status' => 'asked', 'cost' => 11]);
        $this->travel(2)->hours();
        $this->answer = ['status' => 'failed', 'note' => 'They asked for no more messages.'];
        $this->run1();
        $this->assertSame(['failed', 0.0], [FollowUp::where('name', 'X')->sole()->status, FollowUp::where('name', 'X')->sole()->cost]);
        $f = FollowUp::where('name', 'Gone Shop')->sole();
        $this->assertSame(['failed', 0.0, 'They asked for no more messages.'], [$f->status, $f->cost, $f->note]);
    }

    public function test_live_needs_a_limit_a_practice_run_and_accounting_on_live(): void
    {
        $this->as(UserRole::SalesMarketing);
        $this->patchJson('/api/admin/follow-ups', ['mode' => 'live'])->assertForbidden();
        $this->as(UserRole::Admin);
        $this->setup['mode'] = 'practice';
        $no = $this->patchJson('/api/admin/follow-ups', ['mode' => 'live'])->assertUnprocessable()->json('message');
        foreach (['most to spend', 'Practice', 'Live in accounting'] as $part) {
            $this->assertStringContainsString($part, $no);
        }
        $this->assertSame('off', FollowUpSetting::row()->mode);

        $this->agree('Gone Shop');
        $this->patchJson('/api/admin/follow-ups', ['mode' => 'practice', 'month_limit' => 500])->assertOk()->assertJsonPath('mode', 'practice');
        $this->run1();
        $this->setup['mode'] = 'live';
        $this->patchJson('/api/admin/follow-ups', ['mode' => 'live'])->assertOk()->assertJsonPath('mode', 'live');
        // Live without a limit can't be left behind either.
        $this->patchJson('/api/admin/follow-ups', ['month_limit' => null])->assertUnprocessable();
        // What Practice wrote doesn't count as written.
        $this->run1();
        $this->assertCount(1, $this->sent);
    }

    public function test_sales_notes_an_agreement_and_sees_no_money(): void
    {
        $u = $this->as(UserRole::SalesMarketing);
        $r = $this->getJson('/api/follow-ups')->assertOk()->assertJsonMissingPath('costs')->assertJsonMissingPath('settings')->assertJsonMissingPath('data.0.charges_ever');
        $this->assertSame(['ask', 'ask'], array_column($r->json('data'), 'state'));
        $this->postJson('/api/follow-ups/agreed', ['vendor' => 'Gone Shop', 'how' => 'phone', 'agreed_on' => '2027-02-01'])->assertUnprocessable();
        $this->postJson('/api/follow-ups/agreed', ['vendor' => 'Gone Shop', 'how' => 'guess', 'agreed_on' => '2027-01-03'])->assertUnprocessable();
        $this->postJson('/api/follow-ups/agreed', ['vendor' => 'Gone Shop', 'how' => 'in person', 'agreed_on' => '2027-01-03'])->assertOk();
        $this->assertSame([$u->id, 'in person'], [VendorConsent::sole()->noted_by, VendorConsent::sole()->how]);
        $this->assertSame('ready', $this->states()['Gone Shop']);
        $this->as(UserRole::ContentCreator);
        $this->getJson('/api/follow-ups')->assertForbidden();
    }

    public function test_the_estimate_says_what_it_would_cost_now_and_if_everybody_agreed(): void
    {
        $this->vendor('No Number', 'stopped', null);
        $this->vendor('Tiny', 'stopped', '9800000011', ['ever' => 5]);
        $this->vendor('Long Gone', 'stopped', '9800000012', ['last_parcel_on' => '2025-01-01']);
        $this->agree('Less Shop');
        $this->as(UserRole::Admin);
        $r = $this->getJson('/api/follow-ups')->assertOk();
        $this->assertSame(3, $r->json('counts.'));
        $this->assertEquals([['vendors' => 1, 'first' => 11, 'most' => 22], ['vendors' => 2, 'first' => 22, 'most' => 55]], [$r->json('estimate.agreed'), $r->json('estimate.everybody')]);
        $this->assertSame(1, $r->json('counts.number'));
    }

    public function test_one_that_falls_and_then_stops_is_not_started_over(): void
    {
        $today = Carbon::parse('2027-02-01', 'Asia/Kathmandu');
        $had = [['reason' => 'falling', 'round' => '2027-01-04', 'step' => 1]];
        $this->assertNull(FollowUpPlan::due(['group' => 'stopped', 'days' => 31, 'ever' => 400], $had, $today, 20, 180));
        $this->assertSame(1, FollowUpPlan::due(['group' => 'stopped', 'days' => 31, 'ever' => 400], $had, $today->copy()->addDays(70), 20, 180)['step']);
    }
}
