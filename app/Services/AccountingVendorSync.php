<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pushes marketing clients to the accounting system's vendor directory, keeping
 * the two in sync. Driven by ClientObserver (on create/update) and by the
 * partners:backfill-clients command.
 *
 * Accounting dedupes on the normalized phone, so re-sends are safe and never
 * create duplicates. Best-effort and a silent no-op until ACCOUNTING_VENDORS_URL
 * is set — it never throws into the caller (a client save must succeed even if
 * accounting is down).
 *
 * Only the safe common subset is shared (name, mobile, email, address,
 * business_type, birthday) — CRM fields (status, KYC, revenue, socials) never
 * leave marketing. Accounting ignores keys it doesn't know, so sending
 * birthday is safe before its vendor form has the field.
 */
class AccountingVendorSync
{
    private const TIMEOUT_SECONDS = 8;

    private const BATCH_SIZE = 200;

    public function push(Client $client): bool
    {
        return $this->send(collect([$client])) === 1;
    }

    public function pushMany(Collection $clients): int
    {
        return (int) $clients
            ->chunk(self::BATCH_SIZE)
            ->sum(fn (Collection $batch) => $this->send($batch->values()));
    }

    private function send(Collection $clients): int
    {
        if ($clients->isEmpty()) {
            return 0;
        }

        $url = trim((string) config('services.accounting.vendors_url'));
        $token = trim((string) config('services.accounting.api_token'));

        if ($url === '') {
            return 0; // silent no-op until configured
        }

        $payload = [
            'source' => 'marketing-crm',
            'clients' => $clients->map(fn (Client $c) => [
                'name' => $c->name,
                'phone' => $c->mobile,
                'email' => $c->email,
                'address' => $c->address,
                'business_type' => $c->business_type,
                'birthday' => $c->birthday?->toDateString(),
            ])->all(),
        ];

        try {
            $request = Http::timeout(self::TIMEOUT_SECONDS)->asJson();
            if ($token !== '') {
                $request = $request->withToken($token);
            }
            $response = $request->post($url, $payload);
        } catch (\Throwable $e) {
            Log::warning('AccountingVendorSync request failed', ['error' => $e->getMessage()]);

            return 0;
        }

        if (! $response->successful()) {
            Log::warning('AccountingVendorSync non-2xx response', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            return 0;
        }

        return $clients->count();
    }
}
