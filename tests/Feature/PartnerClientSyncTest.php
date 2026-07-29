<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Bidirectional client <-> accounting-vendor sync on the marketing side:
 * inbound upsert (deduped by normalized phone, email-collision safe, no loop)
 * and outbound push (ClientObserver).
 */
class PartnerClientSyncTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'partner-secret';
    private const VENDORS_URL = 'https://accounts.test/api/marketing/vendors';
    private const URI = '/api/webhooks/partner-clients';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.packrs.webhook_secret' => self::SECRET,
            'services.accounting.vendors_url' => self::VENDORS_URL,
            'services.accounting.api_token' => 'acc-token',
        ]);
    }

    private function postClients(array $clients, ?string $token = self::SECRET)
    {
        $req = $token === null ? $this : $this->withToken($token);

        return $req->postJson(self::URI, ['clients' => $clients]);
    }

    public function test_inbound_creates_client_and_dedupes_by_normalized_phone(): void
    {
        Http::fake(); // outbound must stay silent (loop guard)

        $this->postClients([
            ['name' => 'Acme Vendor', 'phone' => '+977 980-1111111', 'email' => 'a@acme.test'],
        ])->assertOk()->assertJson(['created' => 1, 'updated' => 0]);

        $client = Client::firstOrFail();
        $this->assertSame('9801111111', $client->phone_normalized);
        $this->assertSame('New', $client->status->value);

        // Same number, different format → updates in place, no duplicate.
        $this->postClients([['name' => 'Acme Pvt', 'phone' => '0980-1111111']])
            ->assertOk()->assertJson(['created' => 0, 'updated' => 1]);

        $this->assertSame(1, Client::count());
        $this->assertSame('Acme Pvt', $client->fresh()->name);

        Http::assertNothingSent(); // inbound must not bounce back out
    }

    public function test_inbound_accepts_vendor_without_email(): void
    {
        Http::fake();
        $this->postClients([['name' => 'No Email Vendor', 'phone' => '9802223333']])
            ->assertOk()->assertJson(['created' => 1]);

        $this->assertNull(Client::firstOrFail()->email);
    }

    public function test_inbound_drops_email_that_would_collide_with_another_client(): void
    {
        Http::fake();
        // Seed a client owning the email.
        $this->postClients([['name' => 'Owner', 'phone' => '9804445555', 'email' => 'shared@x.test']])
            ->assertOk();

        // A different person (different phone) arrives carrying the same email.
        $this->postClients([['name' => 'Other', 'phone' => '9806667777', 'email' => 'shared@x.test']])
            ->assertOk()->assertJson(['created' => 1]);

        $this->assertSame(2, Client::count());
        $this->assertNull(Client::where('phone_normalized', '9806667777')->value('email'));
        $this->assertSame('shared@x.test', Client::where('phone_normalized', '9804445555')->value('email'));
    }

    public function test_inbound_stores_business_type(): void
    {
        Http::fake();

        $this->postClients([
            ['name' => 'Typed Vendor', 'phone' => '9808881111', 'business_type' => 'Restaurant'],
        ])->assertOk()->assertJson(['created' => 1]);

        $this->assertSame('Restaurant', Client::firstOrFail()->business_type);

        // A push without business_type must not wipe the stored value.
        $this->postClients([['name' => 'Typed Vendor', 'phone' => '9808881111']])
            ->assertOk()->assertJson(['updated' => 1]);

        $this->assertSame('Restaurant', Client::firstOrFail()->fresh()->business_type);
    }

    public function test_inbound_stores_birthday_and_keeps_it_when_omitted(): void
    {
        Http::fake();

        // Accounting may send a full datetime — it lands as a plain date.
        $this->postClients([
            ['name' => 'Dated Vendor', 'phone' => '9808882222', 'birthday' => '1990-07-29T00:00:00Z'],
        ])->assertOk()->assertJson(['created' => 1]);

        $this->assertSame('1990-07-29', Client::firstOrFail()->birthday->toDateString());

        // A push without birthday must not wipe the stored value.
        $this->postClients([['name' => 'Dated Vendor', 'phone' => '9808882222']])
            ->assertOk()->assertJson(['updated' => 1]);

        $this->assertSame('1990-07-29', Client::firstOrFail()->fresh()->birthday->toDateString());
    }

    public function test_inbound_rejects_a_birthday_in_the_future(): void
    {
        Http::fake();

        $this->postClients([
            ['name' => 'Future Vendor', 'phone' => '9808883333', 'birthday' => '2099-01-01'],
        ])->assertStatus(422);

        $this->assertSame(0, Client::count());
    }

    public function test_inbound_rejects_bad_token(): void
    {
        Http::fake();
        $this->postClients([['name' => 'X', 'phone' => '9801112222']], token: 'wrong')->assertStatus(401);
        $this->postClients([['name' => 'X', 'phone' => '9801112222']], token: null)->assertStatus(401);
        $this->assertSame(0, Client::count());
    }

    public function test_outbound_pushes_client_create_to_accounting(): void
    {
        Http::fake([self::VENDORS_URL => Http::response(['ok' => true], 200)]);

        Client::create([
            'name' => 'New Lead',
            'mobile' => '+977 9808889999',
            'email' => 'lead@x.test',
            'business_type' => 'Retail',
            'birthday' => '1990-07-29',
        ]);

        Http::assertSent(function (ClientRequest $r) {
            $row = $r['clients'][0] ?? [];

            return $r->url() === self::VENDORS_URL
                && $r->hasHeader('Authorization', 'Bearer acc-token')
                && $row['name'] === 'New Lead'
                && $row['phone'] === '+977 9808889999'
                && $row['business_type'] === 'Retail'
                && $row['birthday'] === '1990-07-29';
        });
    }

    public function test_outbound_sends_a_null_birthday_when_the_client_has_none(): void
    {
        Http::fake([self::VENDORS_URL => Http::response(['ok' => true], 200)]);

        Client::create(['name' => 'No Birthday', 'mobile' => '9807776666', 'email' => 'nb@x.test']);

        Http::assertSent(fn (ClientRequest $r) => array_key_exists('birthday', $r['clients'][0])
            && $r['clients'][0]['birthday'] === null);
    }
}
