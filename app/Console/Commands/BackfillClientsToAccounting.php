<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\AccountingVendorSync;
use Illuminate\Console\Command;

/**
 * One-time reconciliation: push every existing client to accounting's vendor
 * directory. Accounting dedupes on normalized phone, so this is safe to re-run.
 * Use after go-live to seed accounting from the current client list.
 */
class BackfillClientsToAccounting extends Command
{
    protected $signature = 'partners:backfill-clients {--dry-run : Count without sending}';

    protected $description = 'Push all existing clients to the accounting vendor directory.';

    public function handle(AccountingVendorSync $sync): int
    {
        $clients = Client::query()->whereNull('added_from')->get();
        $this->info("Found {$clients->count()} client(s).");

        if ($this->option('dry-run') || $clients->isEmpty()) {
            return self::SUCCESS;
        }

        $sent = $sync->pushMany($clients);
        $this->info("Pushed {$sent}/{$clients->count()} client(s) to accounting.");

        return $sent === $clients->count() ? self::SUCCESS : self::FAILURE;
    }
}
