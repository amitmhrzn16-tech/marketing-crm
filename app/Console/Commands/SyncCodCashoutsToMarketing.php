<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CodCashout;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Outbound sync: push unsynced (or re-syncable) COD cashout rows to the
   * marketing CRM's webhook endpoint.
   *
   * Contract enforced by the receiver:
   *   - POST JSON to MARKETING_SYNC_URL
   *   - Authorization: Bearer <MARKETING_SYNC_SECRET>
   *   - Body: { source, synced_at, cod_cashouts: [...] }, max 200 records/call
   *   - Receiver upserts by id — replays are safe, never duplicates
   *   - Mark marketing_synced_at ONLY on a 2xx; leave NULL on any error so
   *     the row is retried on the next scheduled run
   *
   * A row is (re-)sent when:
   *   - marketing_synced_at IS NULL  (never delivered), OR
   *   - source_updated_at > marketing_synced_at  (status/amounts changed)
   *
   * Schedule: registered in routes/console.php (hourly).
   */
class SyncCodCashoutsToMarketing extends Command
  {
        protected $signature = 'crm:sync-cod-cashouts-marketing
                                {--dry-run : Print the payload without sending}';

    protected $description = 'Push unsynced / updated COD cashout rows to the marketing CRM webhook.';

    /** Maximum records per HTTP request (receiver enforces ≤200). */
    private const BATCH_SIZE = 200;

    /** HTTP timeout per request in seconds. */
    private const TIMEOUT_SECONDS = 14;

    public function handle(): int
    {
              $url    = config('services.marketing_crm.sync_url');
              $secret = config('services.marketing_crm.sync_secret');

            if (empty($url) || empty($secret)) {
                          $this->error('MARKETING_SYNC_URL or MARKETING_SYNC_SECRET is not set — aborting sync.');
                          Log::warning('crm.cod_cashouts.marketing_sync.misconfigured', [
                                                       'url_set'    => !empty($url),
                                                       'secret_set' => !empty($secret),
                                                   ]);
                          return self::FAILURE;
            }

            $dryRun = (bool) $this->option('dry-run');

            // Rows that have never been synced OR whose source data changed after
            // the last successful delivery.
            $query = CodCashout::query()
                          ->where(function ($q) {
                                            $q->whereNull('marketing_synced_at')
                                                                ->orWhereColumn('source_updated_at', '>', 'marketing_synced_at');
                          })
                          ->orderBy('id');

            $total     = $query->count();
              $sent      = 0;
              $failed    = 0;

            if ($total === 0) {
                          $this->info('Nothing to sync — all rows are up to date.');
                          return self::SUCCESS;
            }

            $this->info("Syncing {$total} row(s) to marketing CRM in batches of " . self::BATCH_SIZE . '…');

            $query->chunk(self::BATCH_SIZE, function ($batch) use ($url, $secret, $dryRun, &$sent, &$failed) {
                          $syncedAt = now()->toIso8601String();

                                      $payload = [
                                                        'source'       => 'packrs-accounting',
                                                        'synced_at'    => $syncedAt,
                                                        'cod_cashouts' => $batch->map(fn (CodCashout $c) => [
                                                                              'id'                => $c->packrs_id,
                                                                              'company_id'        => $c->company_id,
                                                                              'vendor_name'       => $c->vendor_name,
                                                                              'vendor_phone'      => $c->vendor_phone,
                                                                              'vendor_email'      => $c->vendor_email,
                                                                              'vendor_type'       => $c->vendor_type,
                                                                              'date'              => $c->cashout_date?->toDateString(),
                                                                              'collection_amount' => $c->collection_amount,
                                                                              'cashout_amount'    => $c->cashout_amount,
                                                                              'commission'        => $c->commission,
                                                                              'total_charges'     => $c->total_charges,
                                                                              'payment_method'    => $c->payment_method,
                                                                              'reference_no'      => $c->reference_no,
                                                                              'status'            => $c->status,
                                                                              'updated_at'        => $c->source_updated_at?->toIso8601String(),
                                                                          ])->values()->all(),
                                                    ];

                                      if ($dryRun) {
                                                        $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                                                        $sent += $batch->count();
                                                        return;
                                      }

                                      try {
                                                        $response = Http::withToken($secret)
                                                                              ->timeout(self::TIMEOUT_SECONDS)
                                                                              ->post($url, $payload);

                                                        if ($response->successful()) {
                                                                              // Mark every row in this batch as synced — only on 2xx.
                                                            $now = now();
                                                                              CodCashout::whereIn('id', $batch->pluck('id'))
                                                                                                        ->update(['marketing_synced_at' => $now]);

                                                            $sent += $batch->count();

                                                            Log::info('crm.cod_cashouts.marketing_sync.batch_ok', [
                                                                                              'count'  => $batch->count(),
                                                                                              'status' => $response->status(),
                                                                                          ]);
                                                        } else {
                                                                              // Non-2xx: leave marketing_synced_at untouched so the whole
                                                            // batch is retried on the next run (receiver upserts by id,
                                                            // so replays are safe).
                                                            $failed += $batch->count();

                                                            Log::warning('crm.cod_cashouts.marketing_sync.batch_non2xx', [
                                                                                                 'count'  => $batch->count(),
                                                                                                 'status' => $response->status(),
                                                                                                 'body'   => substr($response->body(), 0, 500),
                                                                                             ]);
                                                        }
                                      } catch (\Illuminate\Http\Client\ConnectionException $e) {
                                                        $failed += $batch->count();

                              Log::warning('crm.cod_cashouts.marketing_sync.batch_timeout', [
                                                               'count' => $batch->count(),
                                                               'error' => $e->getMessage(),
                                                           ]);
                                      }
            });

            $label = $dryRun ? '[DRY-RUN] ' : '';
              $this->info("{$label}Done — sent: {$sent}, failed/deferred: {$failed}.");

            return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
  }
