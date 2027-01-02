<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CodCashout;
use App\Models\VendorLink;
use App\Support\PhoneNormalizer;
use App\Support\ShopName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Inbound batch webhook for COD cashout records pushed from the
 * packrs-accounting system.
 *
 * Contract (the sender marks rows synced only on a 2xx):
 *   - Bearer-token auth via PACKRS_WEBHOOK_SECRET, constant-time compared.
 *     Missing/empty/mismatch → 401 and nothing is stored.
 *   - Delivery is AT-LEAST-ONCE: the same `id` is re-sent whenever the cashout
 *     changes (pending → completed → cancelled) or after a network failure.
 *     We upsert on `packrs_id`, so replays update in place and never dup.
 *   - The whole batch is persisted in one transaction. Any persistence error
 *     rolls back and returns 5xx so the sender safely retries the same batch.
 */
class PackrsCashoutWebhookController extends Controller
{
    /**
     * POST /api/webhooks/packrs-cod-cashouts
     */
    public function store(Request $request): JsonResponse
    {
        if (!$this->authorizeCaller($request)) {
            return response()->json(['ok' => false, 'error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'source'                       => 'sometimes|nullable|string|max:120',
            'synced_at'                    => 'sometimes|nullable|date',
            'cod_cashouts'                 => 'present|array|max:200',
            'cod_cashouts.*.id'            => 'required|string|max:64',
            'cod_cashouts.*.company_id'    => 'nullable|string|max:64',
            'cod_cashouts.*.vendor_name'   => 'nullable|string|max:191',
            'cod_cashouts.*.vendor_phone'  => 'nullable|string|max:40',
            'cod_cashouts.*.vendor_email'  => 'nullable|string|max:191',
            'cod_cashouts.*.vendor_type'   => 'nullable|string|max:40',
            'cod_cashouts.*.date'          => 'nullable|date',
            'cod_cashouts.*.collection_amount' => 'nullable|numeric',
            'cod_cashouts.*.cashout_amount'    => 'nullable|numeric',
            'cod_cashouts.*.commission'        => 'nullable|numeric',
            'cod_cashouts.*.total_charges'     => 'nullable|numeric',
            'cod_cashouts.*.payment_method'    => 'nullable|string|max:40',
            'cod_cashouts.*.reference_no'      => 'nullable|string|max:120',
            'cod_cashouts.*.status'            => 'required|string|in:pending,completed,cancelled',
            'cod_cashouts.*.updated_at'        => 'nullable|date',
        ]);

        $rows = $data['cod_cashouts'];

        try {
            $result = DB::transaction(function () use ($rows): array {
                $vendorIndex = $this->vendorIndex($rows);

                $created = 0;
                $updated = 0;

                foreach ($rows as $row) {
                    $cashout = CodCashout::updateOrCreate(
                        ['packrs_id' => $row['id']],
                        [
                            'client_id'         => $this->matchClientId($vendorIndex, $row),
                            'company_id'        => $row['company_id']     ?? null,
                            'vendor_name'       => $row['vendor_name']    ?? null,
                            'vendor_phone'      => $row['vendor_phone']   ?? null,
                            'vendor_email'      => $row['vendor_email']   ?? null,
                            'vendor_type'       => $row['vendor_type']    ?? null,
                            'cashout_date'      => $row['date']           ?? null,
                            'collection_amount' => $row['collection_amount'] ?? 0,
                            'cashout_amount'    => $row['cashout_amount']    ?? 0,
                            'commission'        => $row['commission']        ?? 0,
                            'total_charges'     => $row['total_charges']     ?? 0,
                            'payment_method'    => $row['payment_method'] ?? null,
                            'reference_no'      => $row['reference_no']   ?? null,
                            'status'            => $row['status'],
                            'source_updated_at' => $row['updated_at']     ?? null,
                        ]
                    );

                    $cashout->wasRecentlyCreated ? $created++ : $updated++;
                }

                return ['created' => $created, 'updated' => $updated];
            });
        } catch (\Throwable $e) {
            // Non-2xx → the sender retries the whole batch; the upsert above
            // makes that replay safe.
            Log::error('webhook.packrs_cod_cashouts.failed', [
                'count' => count($rows),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok'    => false,
                'error' => 'Failed to persist cashouts; safe to retry.',
            ], 500);
        }

        Log::info('webhook.packrs_cod_cashouts.ingested', [
            'received' => count($rows),
            ...$result,
        ]);

        return response()->json([
            'ok'       => true,
            'received' => count($rows),
            'created'  => $result['created'],
            'updated'  => $result['updated'],
        ], 200);
    }

    /**
     * Constant-time Bearer-token check against PACKRS_WEBHOOK_SECRET.
     * Returns false (→ 401) when the secret is unconfigured, so an empty
     * secret can never accidentally accept traffic.
     */
    private function authorizeCaller(Request $request): bool
    {
        $expected = (string) config('services.packrs.webhook_secret');
        if ($expected === '') {
            Log::warning('webhook.packrs_cod_cashouts.secret_not_configured');
            return false;
        }

        $provided = (string) $request->bearerToken();
        if ($provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    /**
     * Build a lookup of local vendors (Clients) keyed by name|phone, restricted
     * to the phones in this batch. The phone is compared as its ten digits. A
     * name somebody settled, or that was listed from the DMS, needs no phone.
     *
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<string,int>  name|phone, or name| alone when settled → client id
     */
    private function vendorIndex(array $rows): array
    {
        $phones = collect($rows)->pluck('vendor_phone')->filter(fn ($p) => is_string($p))
            ->map(fn (string $p) => PhoneNormalizer::canonical($p))->filter()->unique()->values();
        $names = collect($rows)->pluck('vendor_name')->filter(fn ($n) => is_string($n))->map(fn (string $n) => ShopName::key($n))->unique()->values();

        return VendorLink::query()->whereNotNull('client_id')->whereIn('name_key', $names)->get(['name_key', 'client_id'])
            ->mapWithKeys(fn (VendorLink $l) => ["{$l->name_key}|" => $l->client_id])->all()
            + Client::query()->whereIn('phone_normalized', $phones)->get(['id', 'name', 'phone_normalized'])
                ->mapWithKeys(fn (Client $c) => [ShopName::key($c->name).'|'.$c->phone_normalized => $c->id])->all();
    }

    /**
     * @param  array<string,int>  $index
     * @param  array<string,mixed>  $row
     */
    private function matchClientId(array $index, array $row): ?int
    {
        $name = $row['vendor_name'] ?? null;
        if (!is_string($name) || $name === '') {
            return null;
        }
        $key = ShopName::key($name);
        $phone = PhoneNormalizer::canonical(is_string($row['vendor_phone'] ?? null) ? $row['vendor_phone'] : null);

        return $index["{$key}|"] ?? ($phone === null ? null : $index["{$key}|{$phone}"] ?? null);
    }
}
