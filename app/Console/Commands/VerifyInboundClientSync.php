<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Controllers\PartnerClientWebhookController;
use App\Models\Client;
use App\Support\PhoneNormalizer;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Self-contained smoke test for the accounting -> marketing inbound sync.
 *
 * Pushes a synthetic vendor (deliberately with NO email and WITH a
 * business_type) through the real PartnerClientWebhookController — same auth,
 * validation and DB path a real accounting push takes — then verifies the
 * resulting client and cleans up after itself. Proves, against whatever code is
 * actually deployed:
 *
 *   Bug #1  mobile is populated from phone
 *   Bug #2  an email-less vendor creates a client (email column is nullable)
 *   #4/#5   business_type is accepted and stored
 *
 * Safe to run anywhere: it never calls out to accounting (the controller writes
 * under withoutEvents) and deletes the test client unless --keep is given.
 */
class VerifyInboundClientSync extends Command
{
    protected $signature = 'partners:verify-inbound-sync
        {--keep : Leave the test client in place instead of deleting it}';

    protected $description = 'Push a synthetic vendor through the inbound client webhook and verify the fixes are live.';

    public function handle(): int
    {
        $secret = (string) config('services.packrs.webhook_secret');
        if ($secret === '') {
            $this->error('PACKRS_WEBHOOK_SECRET is not configured — real syncs would fail auth (401). Set it and re-run.');

            return self::FAILURE;
        }

        // Time-seeded sentinel number: 10 digits, starts with 9 so it normalizes.
        $phone = '98'.substr((string) time(), -8);
        $canonical = PhoneNormalizer::canonical($phone);
        $this->line("Using test phone <comment>{$phone}</comment> (normalized: {$canonical})");

        if ($canonical !== null && Client::where('phone_normalized', $canonical)->exists()) {
            $this->error("A client with phone_normalized={$canonical} already exists — re-run to get a fresh number.");

            return self::FAILURE;
        }

        $payload = ['clients' => [[
            'name' => 'VERIFY inbound sync',
            'phone' => $phone,
            // no 'email' key on purpose — exercises the nullable path (Bug #2)
            'business_type' => 'VerifyCategory',     // exercises #4/#5
        ]]];

        $request = Request::create(
            '/api/webhooks/partner-clients',
            'POST',
            [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$secret],
            (string) json_encode($payload),
        );

        try {
            $response = app(PartnerClientWebhookController::class)->store($request);
        } catch (\Throwable $e) {
            $this->error('Webhook threw an exception — likely the migration is not deployed on this server:');
            $this->error('  '.$e->getMessage());

            return self::FAILURE;
        }

        $body = (array) $response->getData(true);
        $this->line('Webhook response: <comment>'.json_encode($body).'</comment>');

        if (($body['created'] ?? 0) !== 1) {
            $this->error('Expected created=1. The vendor was not created — fix not live, or the test number collided.');
            $this->cleanup($canonical, created: false);

            return self::FAILURE;
        }

        $client = Client::where('phone_normalized', $canonical)->first();
        if ($client === null) {
            $this->error('Webhook reported created=1 but no client found — unexpected.');

            return self::FAILURE;
        }

        $checks = [
            'Bug #2  email-less vendor created (email is null)' => $client->email === null,
            'Bug #1  mobile populated from phone'               => $client->mobile === $phone,
            '#4/#5   business_type stored'                      => $client->business_type === 'VerifyCategory',
        ];

        $this->newLine();
        $allPass = true;
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? '<info>  PASS</info>' : '<error>  FAIL</error>')."  {$label}");
            $allPass = $allPass && $ok;
        }
        $this->newLine();

        $this->cleanup($canonical, created: true);

        if ($allPass) {
            $this->info('All checks passed — the inbound sync fixes are live on this server.');

            return self::SUCCESS;
        }

        $this->error('One or more checks failed — see above.');

        return self::FAILURE;
    }

    private function cleanup(?string $canonical, bool $created): void
    {
        if ($this->option('keep') || ! $created || $canonical === null) {
            if ($this->option('keep') && $created) {
                $this->warn('--keep set: test client left in place.');
            }

            return;
        }

        // Delete under withoutEvents so the removal is not mirrored to accounting.
        Client::withoutEvents(function () use ($canonical) {
            Client::where('phone_normalized', $canonical)->delete();
        });
        $this->line('Test client cleaned up.');
    }
}
