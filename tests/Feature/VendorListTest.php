<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\ExecuteAutomationJob;
use App\Models\AutomationTrigger;
use App\Models\Client;
use App\Models\CodCashout;
use App\Models\Lead;
use App\Models\User;
use App\Models\VendorActivity;
use App\Models\VendorCare;
use App\Models\VendorDetail;
use App\Models\VendorFigure;
use App\Models\VendorLink;
use App\Services\VendorLister;
use App\Support\ShopName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Vendors of the DMS become clients here by themselves, once each, and nobody hears of it. Every shop is made up. */
class VendorListTest extends TestCase
{
    use RefreshDatabase;

    private array $vendors;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-02 12:00');
        config(['services.accounting.vendors_url' => 'https://accounts.test/api/marketing/vendors', 'services.accounting.api_token' => 'sample-key']);
        $this->vendors = [
            $this->v('Blue Kite', 1, 300, '9800000031'), $this->v('Red Lamp Store', 2, 40, '9800000032'), $this->v('No Number Shop', 3, 9),
            $this->v('Second Brand', 4, 5, '9800000031'), $this->v('Marigold Collections', 1, 80, '9800000034'), $this->v('Vendor #0', 5, 1),
            $this->v('Gone Last Spring', 250, 0, '9800000036'), $this->v('Known By Number', 1, 20, '9800000037'), $this->v('Never Sent', null, 0, '9800000038'),
        ];
        Http::fake(fn (Sent $r) => str_contains($r->url(), '/vendor-activity')
            ? Http::response(['read_at' => now()->toIso8601String(), 'live_at' => now()->toIso8601String(), 'to' => '2027-01-02', 'problem' => null, 'vendors' => $this->vendors])
            : Http::response(['read_at' => now()->toIso8601String(), 'vendors' => []]));
    }

    private function v(string $name, ?int $daysAgo, int $month, ?string $phone = null): array
    {
        return ['name' => $name, 'phone' => $phone, 'last_parcel_on' => $daysAgo === null ? null : now()->subDays($daysAgo)->toDateString(), 'week' => 0, 'month' => $month, 'before' => 0, 'ever' => $month + 10, 'charges_ever' => 0];
    }

    private function client(string $name, string $mobile, array $more = []): Client
    {
        return Client::withoutEvents(fn () => tap(new Client(['name' => $name, 'mobile' => $mobile, 'phone_normalized' => $mobile, 'status' => 'Added', 'onboarding_date' => '2026-08-01'] + $more))->save())->refresh();
    }

    private function read(): void
    {
        VendorCare::row()->update(['figures_on' => true]);
        $this->artisan('crm:read-vendor-care')->assertSuccessful();
    }

    private function admin(UserRole $role = UserRole::Admin): User
    {
        $user = User::firstOrCreate(['email' => $role->value.'@example.test'], ['name' => 'Sample', 'password' => 'Sample-pass-1', 'role' => $role, 'is_active' => true]);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    private function names(array $rows): array
    {
        return array_column($rows, 'name');
    }

    public function test_nobody_is_added_before_an_admin_has_seen_the_list(): void
    {
        $this->client('Marigold Collection', '9800000099');
        $this->client('Any Name', '9800000037');
        $this->read();
        $this->assertSame(2, Client::count());

        $this->admin();
        $list = $this->getJson('/api/admin/vendor-list')->assertOk();
        $this->assertSame(['Blue Kite', 'Red Lamp Store', 'No Number Shop'], $this->names($list->json('add')));
        $this->assertSame([['Marigold Collections', 'close'], ['Vendor #0', 'odd']], array_map(fn ($a) => [$a['name'], $a['why']], $list->json('ask')));
        $this->assertSame('Marigold Collection', $list->json('ask.0.close.0.name'));
        $this->assertSame([['Second Brand', 'Blue Kite']], array_map(fn ($a) => [$a['name'], $a['with']], $list->json('shared')));
        $this->assertSame([8, 2, false], [$list->json('missing'), $list->json('older'), $list->json('on')]);
        $this->patchJson('/api/admin/vendor-list', ['on' => true])->assertStatus(409);
        // Somebody looked at another list than the one there is now.
        $this->postJson('/api/admin/vendor-list', ['count' => 7])->assertStatus(409);
        $this->assertSame(2, Client::count());
    }

    public function test_they_are_added_once_and_nobody_hears_of_it(): void
    {
        Queue::fake();
        // The welcome message that waits for every new client.
        $welcome = ['name' => 'Welcome', 'is_active' => true, 'event' => 'client.created', 'action' => 'send_sms', 'action_payload' => ['body' => 'Hello'], 'delay_minutes' => 0];
        AutomationTrigger::create($welcome + ['created_by' => $this->admin()->id]);
        $this->read();
        CodCashout::create(['packrs_id' => 'c1', 'vendor_name' => 'blue kite', 'vendor_phone' => '+977 9800000031', 'status' => 'completed']);
        $sent = count(Http::recorded());
        $this->postJson('/api/admin/vendor-list', ['count' => 5])->assertOk()->assertJson(['on' => true, 'listed' => 5]);

        // Only the lists are asked for again. Nothing is posted to accounting, Slack, support or a vendor.
        $this->assertSame([], Http::recorded()->slice($sent)->filter(fn ($pair) => $pair[0]->method() !== 'GET')->all());
        Queue::assertNothingPushed();
        $this->assertSame(0, VendorDetail::count());
        $this->assertDatabaseCount('messages', 0);
        $kite = Client::where('mobile', '9800000031')->sole();
        $this->assertSame(['Blue Kite', 'dms', null, 'Added', '9800000031'], [$kite->name, $kite->added_from, $kite->vendor_state, $kite->status->value, $kite->phone_normalized]);
        $this->assertSame($kite->id, CodCashout::sole()->client_id);
        $this->assertSame($kite->id, VendorActivity::where('name_key', 'second brand')->value('client_id'));

        foreach ([1, 2] as $again) {
            $this->read();
            $this->travel(30)->minutes();
        }
        $this->assertSame(5, Client::count());
        Queue::assertNothingPushed();
        // A change to it doesn't send it to accounting as a new vendor.
        $kite->update(['city' => 'Kathmandu']);
        Http::assertNotSent(fn (Sent $r) => $r->method() === 'POST');
        // One that a person adds still gets its welcome, so the check above means something.
        Client::create(['name' => 'Typed Here', 'mobile' => '9800000090']);
        Queue::assertPushed(ExecuteAutomationJob::class, 1);
    }

    public function test_a_new_vendor_in_the_dms_comes_by_itself_and_gets_its_number_later(): void
    {
        $this->read();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        $this->vendors[] = $this->v('Fresh Start', 0, 1);
        $this->read();
        $fresh = Client::where('name', 'Fresh Start')->sole();
        $this->assertNull($fresh->phone_normalized);
        $this->assertStringStartsWith('No number yet', $fresh->mobile);

        $this->vendors[array_key_last($this->vendors)]['phone'] = '9800000055';
        $this->read();
        $this->assertSame(['9800000055', '9800000055'], [$fresh->refresh()->mobile, $fresh->phone_normalized]);
        $this->assertSame(1, Client::where('name', 'Fresh Start')->count());
    }

    public function test_many_at_once_wait_for_a_person_and_a_pause_holds(): void
    {
        $this->read();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        $words = ['Amber', 'Bison', 'Cedar', 'Dahlia', 'Ember', 'Falcon', 'Ginger', 'Harbor', 'Indigo', 'Jasmine', 'Kettle', 'Lantern', 'Mango', 'Nectar', 'Olive', 'Pepper', 'Quartz', 'Raven', 'Saffron', 'Timber', 'Umbrella', 'Velvet', 'Walnut', 'Xenon', 'Yonder', 'Zephyr'];
        foreach ($words as $w) {
            $this->vendors[] = $this->v("{$w} Trading", 1, 2);
        }
        $this->read();
        $this->assertSame(5, Client::count());
        $this->assertStringContainsString('26 vendors are missing at once', VendorCare::row()->list_problem);

        array_pop($this->vendors);
        $this->admin();
        $this->patchJson('/api/admin/vendor-list', ['on' => false])->assertOk();
        $this->read();
        $this->assertSame(5, Client::count());
        $this->patchJson('/api/admin/vendor-list', ['on' => true])->assertOk();
        $this->read();
        $this->assertSame(30, Client::count());
        $this->assertNull(VendorCare::row()->list_problem);
    }

    public function test_a_person_settles_the_unclear_ones(): void
    {
        $marigold = $this->client('Marigold Collection', '9800000099');
        $this->read();
        $this->admin();
        $this->postJson('/api/admin/vendor-list/settle', ['name' => 'Marigold Collections', 'as' => 'same'])->assertStatus(422);
        $this->postJson('/api/admin/vendor-list/settle', ['name' => 'Marigold Collections', 'as' => 'same', 'client_id' => $marigold->id])->assertOk();
        $this->postJson('/api/admin/vendor-list/settle', ['name' => 'Vendor #0', 'as' => 'out'])->assertOk()->assertJsonPath('ask', [])->assertJsonPath('out', ['Vendor #0']);
        $this->read();
        $this->assertSame($marigold->id, VendorActivity::where('name_key', 'marigold collections')->value('client_id'));
        $this->assertSame(['9800000099', '9800000034'], [$marigold->refresh()->mobile, $marigold->other_phone]);

        // A shop of its own is added at once when the switch is on.
        $this->postJson('/api/admin/vendor-list', ['count' => 4])->assertOk();
        $this->vendors[] = $this->v('Blue Kites', 1, 3, '9800000061');
        $this->read();
        $this->assertDatabaseMissing('clients', ['name' => 'Blue Kites']);
        $this->postJson('/api/admin/vendor-list/settle', ['name' => 'Blue Kites', 'as' => 'own'])->assertOk()->assertJsonPath('ask', []);
        $this->assertDatabaseHas('clients', ['name' => 'Blue Kites', 'mobile' => '9800000061']);
    }

    public function test_a_shared_number_does_not_join_a_shop_whose_name_points_elsewhere(): void
    {
        $other = $this->client('Second Brand.np', '9800000077');
        $this->read();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        $this->read();
        $this->assertNull(VendorActivity::where('name_key', 'second brand')->value('client_id'));
        $ask = app(VendorLister::class)->plan(VendorCare::row())['ask'];
        $this->assertSame([$other->id], array_column(collect($ask)->first(fn ($a) => $a['vendor']->name === 'Second Brand')['close'], 'id'));
    }

    public function test_a_deleted_one_stays_away(): void
    {
        $this->read();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        Client::where('name', 'Red Lamp Store')->sole()->delete();
        $this->read();
        $this->assertDatabaseMissing('clients', ['name' => 'Red Lamp Store']);
        $this->admin();
        $this->assertSame(['Red Lamp Store'], $this->getJson('/api/admin/vendor-list')->json('out'));
    }

    public function test_a_lead_with_the_number_becomes_the_client(): void
    {
        $lead = Lead::withoutEvents(fn () => Lead::create(['name' => 'Kite Lead', 'phone' => '+9779800000031', 'email' => 'kite@example.test', 'source' => 'instagram', 'profile_url' => 'https://www.instagram.com/sample.kite', 'status' => 'contacted']));
        $this->read();
        Queue::fake();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        $kite = Client::where('mobile', '9800000031')->sole();
        $this->assertSame(['kite@example.test', 'https://www.instagram.com/sample.kite'], [$kite->email, $kite->instagram_url]);
        $this->assertSame('converted', $lead->refresh()->status->value);
        Queue::assertNothingPushed();
    }

    public function test_only_an_admin_may_look_or_add(): void
    {
        $this->admin(UserRole::SalesMarketing);
        $this->getJson('/api/admin/vendor-list')->assertForbidden();
        $this->postJson('/api/admin/vendor-list', ['count' => 0])->assertForbidden();
    }

    public function test_other_pages_keep_what_people_typed_apart(): void
    {
        $old = $this->client('Old Friend', '9800000080');
        $old->messages()->create(['channel' => 'whatsapp', 'direction' => 'in', 'body' => 'Namaste', 'status' => 'received']);
        $this->read();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        $this->admin();
        $this->assertSame('Old Friend', $this->getJson('/api/messages/omni')->assertOk()->json('threads.0.name'));
        $this->assertSame(['Old Friend'], $this->names($this->getJson('/api/clients?status=Added&typed=1')->json('data')));
        $this->assertSame(5, $this->getJson('/api/vendors?show=listed')->json('total'));
        $this->assertSame(1, $this->getJson('/api/vendors?show=before')->json('total'));
    }

    public function test_a_cashout_finds_a_settled_vendor_by_its_name(): void
    {
        config(['services.packrs.webhook_secret' => 'sample-secret']);
        $this->read();
        app(VendorLister::class)->addAll(VendorCare::row(), 5);
        $this->withToken('sample-secret')->postJson('/api/webhooks/packrs-cod-cashouts', ['cod_cashouts' => [['id' => 'x1', 'vendor_name' => 'No Number Shop', 'status' => 'completed']]])->assertOk();
        $this->assertSame(VendorLink::where('name_key', 'no number shop')->value('client_id'), CodCashout::sole()->client_id);
        $this->assertNotNull(CodCashout::sole()->client_id);
    }

    #[DataProvider('pairs')]
    public function test_close_names(string $a, string $b, bool $close): void
    {
        $this->assertSame($close, ShopName::close(ShopName::parts($a), ShopName::parts($b)));
    }

    public static function pairs(): array
    {
        return [['Lotus colllection', 'Lotus collections', true], ['Helmet Corner Pvt.Ltd', 'helmets corner', true], ['Rivertown Nepal', 'rivertown.np', true], ['grace work', 'Grace and work', true],
            ['Sample Design', 'Sample Design 1', true], ['Silver Aura', 'silver auro', true], ['Lotus Fashion', 'Orchid Fashion', false], ['Kids Closet', 'Graceful Closet', false], ['Online Shop', 'The Store', false], ['Moon', 'Noon', false]];
    }
}
