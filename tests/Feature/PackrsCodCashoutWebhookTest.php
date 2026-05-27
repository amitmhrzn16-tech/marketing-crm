<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CodCashout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackrsCodCashoutWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const URI    = '/api/webhooks/packrs-cod-cashouts';
    private const SECRET = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.packrs.webhook_secret' => self::SECRET]);
    }

    /** Build one cashout record, overriding any field. */
    private function record(array $overrides = []): array
    {
        return array_merge([
            'id'                => 'cashout-uuid-1',
            'company_id'        => 'company-uuid-1',
            'vendor_name'       => 'Acme Vendor',
            'vendor_phone'      => '9800000000',
            'vendor_email'      => 'ops@acme.test',
            'vendor_type'       => 'merchant',
            'date'              => '2026-05-01',
            'collection_amount' => 10000.00,
            'cashout_amount'    => 9300.00,
            'commission'        => 500.00,
            'total_charges'     => 700.00,
            'payment_method'    => 'bank',
            'reference_no'      => 'COD-A',
            'status'            => 'pending',
            'updated_at'        => '2026-05-01T09:00:00+00:00',
        ], $overrides);
    }

    private function postBatch(array $cashouts, ?string $token = self::SECRET)
    {
        $headers = $token === null ? [] : ['Authorization' => "Bearer {$token}"];

        return $this->postJson(self::URI, [
            'source'       => 'packrs-accounting',
            'synced_at'    => '2026-05-27T10:00:00+00:00',
            'cod_cashouts' => $cashouts,
        ], $headers);
    }

    public function test_valid_batch_upserts_and_links_matching_vendor(): void
    {
        // Local vendor matched case-insensitively on name + phone.
        $client = Client::create([
            'name'   => 'Acme Vendor',
            'mobile' => '9800000000',
            'email'  => 'acme@vendor.test',
        ]);

        $response = $this->postBatch([
            $this->record(['id' => 'a1', 'vendor_name' => 'acme vendor']), // matches client
            $this->record(['id' => 'b2', 'vendor_name' => 'Unknown LLC', 'vendor_phone' => '9811111111']),
        ]);

        $response->assertOk()->assertJson([
            'ok'       => true,
            'received' => 2,
            'created'  => 2,
            'updated'  => 0,
        ]);

        $this->assertDatabaseCount('cod_cashouts', 2);

        // Matched record is linked to the local client.
        $this->assertSame($client->id, CodCashout::where('packrs_id', 'a1')->value('client_id'));

        // Unmatched record is still stored, with a null vendor link.
        $this->assertNull(CodCashout::where('packrs_id', 'b2')->value('client_id'));
    }

    public function test_resending_same_id_updates_in_place_without_duplicating(): void
    {
        $this->postBatch([$this->record(['id' => 'dup-1', 'cashout_amount' => 9300.00])])->assertOk();
        $this->assertDatabaseCount('cod_cashouts', 1);

        // Same id re-sent with a changed amount (at-least-once replay).
        $this->postBatch([$this->record(['id' => 'dup-1', 'cashout_amount' => 8800.00])])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1]);

        $this->assertDatabaseCount('cod_cashouts', 1);
        $this->assertSame('8800.00', CodCashout::where('packrs_id', 'dup-1')->value('cashout_amount'));
    }

    public function test_changed_status_overwrites_existing_record(): void
    {
        $this->postBatch([$this->record(['id' => 's-1', 'status' => 'pending'])])->assertOk();
        $this->assertSame('pending', CodCashout::where('packrs_id', 's-1')->value('status'));

        $this->postBatch([$this->record(['id' => 's-1', 'status' => 'completed'])])->assertOk();
        $this->assertSame('completed', CodCashout::where('packrs_id', 's-1')->value('status'));

        $this->postBatch([$this->record(['id' => 's-1', 'status' => 'cancelled'])])->assertOk();
        $this->assertSame('cancelled', CodCashout::where('packrs_id', 's-1')->value('status'));

        $this->assertDatabaseCount('cod_cashouts', 1);
    }

    public function test_wrong_token_returns_401_and_stores_nothing(): void
    {
        $this->postBatch([$this->record()], token: 'not-the-secret')->assertStatus(401);
        $this->assertDatabaseCount('cod_cashouts', 0);
    }

    public function test_missing_token_returns_401_and_stores_nothing(): void
    {
        $this->postBatch([$this->record()], token: null)->assertStatus(401);
        $this->assertDatabaseCount('cod_cashouts', 0);
    }

    public function test_malformed_record_is_rejected_with_422(): void
    {
        // Missing required `id` and invalid status.
        $this->postBatch([['vendor_name' => 'No Id', 'status' => 'weird']])
            ->assertStatus(422);

        $this->assertDatabaseCount('cod_cashouts', 0);
    }
}
