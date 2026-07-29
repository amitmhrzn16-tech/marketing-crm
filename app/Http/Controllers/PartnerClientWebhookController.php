<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Inbound: upsert clients pushed FROM the accounting system's vendor directory.
 *
 * Auth: shared Bearer secret (PACKRS_WEBHOOK_SECRET), constant-time compared —
 * the same credential the COD cashout webhook uses.
 *
 * Dedupe key is the normalized phone (PhoneNormalizer); re-sends and differing
 * formats never create duplicates. Email is optional (accounting vendors often
 * lack one) and skipped when it would collide with a *different* client, since
 * marketing enforces a unique email — we never fail the whole batch over it.
 *
 * Writes run under Client::withoutEvents so the ClientObserver does NOT fire and
 * bounce the record straight back to accounting — the loop guard for the
 * bidirectional sync. phone_normalized is set explicitly since the model's
 * saving hook is skipped under withoutEvents.
 */
class PartnerClientWebhookController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        if (! $this->authorizeCaller($request)) {
            return response()->json(['ok' => false, 'error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'clients' => 'present|array|max:500',
            'clients.*.name' => 'required|string|max:160',
            'clients.*.phone' => 'required|string|max:40',
            'clients.*.email' => 'nullable|email|max:160',
            'clients.*.address' => 'nullable|string|max:255',
            'clients.*.business_type' => 'nullable|string|max:120',
            'clients.*.birthday' => 'nullable|date|before_or_equal:today',
        ]);

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($data['clients'] as $row) {
            $canonical = PhoneNormalizer::canonical($row['phone']);
            if ($canonical === null) {
                $skipped++; // unusable phone → can't dedupe safely, skip
                continue;
            }

            $existing = Client::where('phone_normalized', $canonical)->first();

            $attributes = [
                'name' => $row['name'],
                'mobile' => $row['phone'],
                'phone_normalized' => $canonical,
                'address' => $row['address'] ?? ($existing->address ?? null),
                // Industry category, shared as business_type on both systems;
                // keep the existing value when the push omits it.
                'business_type' => $row['business_type'] ?? ($existing->business_type ?? null),
                // Drives the dashboard birthday panel; same keep-on-omit rule,
                // normalized to Y-m-d since accounting may send a full datetime.
                'birthday' => isset($row['birthday'])
                    ? Carbon::parse($row['birthday'])->toDateString()
                    : ($existing?->birthday?->toDateString()),
            ];

            // Only set email when it won't trip the unique index on another row.
            $email = $row['email'] ?? null;
            if ($email !== null && ! $this->emailTakenByOther($email, $existing?->id)) {
                $attributes['email'] = $email;
            }

            Client::withoutEvents(function () use ($existing, $attributes, &$created, &$updated) {
                if ($existing) {
                    $existing->update($attributes);
                    $updated++;
                } else {
                    // withoutEvents skips the model's creating hook, so set the
                    // NOT NULL defaults (onboarding_date, status) explicitly.
                    Client::create($attributes + [
                        'status' => 'New',
                        'onboarding_date' => now()->toDateString(),
                    ]);
                    $created++;
                }
            });
        }

        Log::info('webhook.partner_clients.upsert', compact('created', 'updated', 'skipped'));

        return response()->json([
            'ok' => true,
            'received' => count($data['clients']),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    private function emailTakenByOther(string $email, ?int $exceptId): bool
    {
        return Client::where('email', $email)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * Constant-time Bearer check against PACKRS_WEBHOOK_SECRET. Empty secret
     * always rejects, so it can never accidentally accept traffic.
     */
    private function authorizeCaller(Request $request): bool
    {
        $expected = (string) config('services.packrs.webhook_secret');
        if ($expected === '') {
            Log::warning('webhook.partner_clients.secret_not_configured');

            return false;
        }

        $provided = (string) $request->bearerToken();

        return $provided !== '' && hash_equals($expected, $provided);
    }
}
