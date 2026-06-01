<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CodCashout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncCodCashoutsToMarketingTest extends TestCase
{
    use RefreshDatabase;

    private const URL    = 'https://crm.test/sync';
    private const SECRET = 'test-sync-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.marketing_crm.sync_url'    => self::URL,
            'services.marketing_crm.sync_secret' => self::SECRET,
        ]);
    }

    /** Create one cashout row, overriding any field. */
    private function cashout(array $overrides = []): CodCashout
    {
        return CodCashout::create(array_merge([
            'packrs_id'         => 'cashout-1',
            'company_id'        => 'company-1',
            'vendor_name'       => 'Acme Vendor',
            'vendor_phone'      => '9800000000',
            'vendor_email'      => 'ops@acme.test',
            'vendor_type'       => 'merchant',
            'cashout_date'      => '2026-05-01',
            'collection_amount' => 10000.00,
            'cashout_amount'    => 9300.00,
            'commission'        => 500.00,
            'total_charges'     => 700.00,
            'payment_method'    => 'bank',
            'reference_no'      => 'COD-A',
            'status'            => 'pending',
            'source_updated_at' => '2026-05-01T09:00:00+00:00',
            'marketing_synced_at' => null,
        ], $overrides));
    }

    public function test_successful_2xx_sends_batch_and_stamps_synced_at(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true], 200)]);

        $row = $this->cashout(['packrs_id' => 'p-1']);

        $this->artisan('crm:sync-cod-cashouts-marketing')->assertExitCode(0);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === self::URL
                && $request->hasHeader('Authorization', 'Bearer ' . self::SECRET)
                && $body['source'] === 'packrs-accounting'
                && count($body['cod_cashouts']) === 1
                && $body['cod_cashouts'][0]['id'] === 'p-1';
        });

        $this->assertNotNull($row->fresh()->marketing_synced_at);
    }

    public function test_only_eligible_rows_are_sent(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true], 200)]);

        // Never synced — eligible.
        $never = $this->cashout(['packrs_id' => 'never', 'marketing_synced_at' => null]);

        // Changed since last sync (source newer than synced) — eligible.
        $changed = $this->cashout([
            'packrs_id'           => 'changed',
            'source_updated_at'   => '2026-05-10T09:00:00+00:00',
            'marketing_synced_at' => '2026-05-05T09:00:00+00:00',
        ]);

        // Already up to date (synced after source) — skipped.
        $upToDate = $this->cashout([
            'packrs_id'           => 'uptodate',
            'source_updated_at'   => '2026-05-01T09:00:00+00:00',
            'marketing_synced_at' => '2026-05-09T09:00:00+00:00',
        ]);

        $this->artisan('crm:sync-cod-cashouts-marketing')->assertExitCode(0);

        Http::assertSent(function (Request $request) {
            $ids = array_column($request->data()['cod_cashouts'], 'id');
            sort($ids);

            return $ids === ['changed', 'never'];
        });

        // The up-to-date row's timestamp is left untouched.
        $this->assertSame(
            '2026-05-09 09:00:00',
            $upToDate->fresh()->marketing_synced_at->toDateTimeString()
        );
    }

    public function test_non_2xx_leaves_row_unsynced_and_fails(): void
    {
        Http::fake([self::URL => Http::response('boom', 500)]);

        $row = $this->cashout(['packrs_id' => 'p-err']);

        $this->artisan('crm:sync-cod-cashouts-marketing')->assertExitCode(1);

        $this->assertNull($row->fresh()->marketing_synced_at);
    }

    public function test_connection_timeout_leaves_row_unsynced_and_fails(): void
    {
        Http::fake(function () {
            throw new ConnectionException('timed out');
        });

        $row = $this->cashout(['packrs_id' => 'p-timeout']);

        $this->artisan('crm:sync-cod-cashouts-marketing')->assertExitCode(1);

        $this->assertNull($row->fresh()->marketing_synced_at);
    }

    public function test_dry_run_sends_nothing_and_does_not_stamp(): void
    {
        Http::fake();

        $row = $this->cashout(['packrs_id' => 'p-dry']);

        $this->artisan('crm:sync-cod-cashouts-marketing', ['--dry-run' => true])
            ->assertExitCode(0);

        Http::assertNothingSent();
        $this->assertNull($row->fresh()->marketing_synced_at);
    }

    public function test_missing_config_aborts_without_sending(): void
    {
        config([
            'services.marketing_crm.sync_url'    => null,
            'services.marketing_crm.sync_secret' => null,
        ]);
        Http::fake();

        $row = $this->cashout(['packrs_id' => 'p-noconf']);

        $this->artisan('crm:sync-cod-cashouts-marketing')->assertExitCode(1);

        Http::assertNothingSent();
        $this->assertNull($row->fresh()->marketing_synced_at);
    }
}
