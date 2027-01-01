<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * The owner asked for leads 262 to 399 to go: an import saved them without a name. They go only
 * if all 138 are exactly as described, and after a backup of the whole database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }
        try {
            Artisan::call('crm:delete-leads', ['from' => 262, 'to' => 399, '--expect' => 138, '--name' => 'Unknown', '--source' => 'import', '--status' => 'lost', '--created' => '2027-01-01', '--go' => true]);
            echo "\n  ".str_replace("\n", "\n  ", trim(Artisan::output()))."\n";
        } catch (\Throwable $e) {
            // The rest of the update should not wait for this.
            report($e);
            echo "\n  Nothing was deleted: {$e->getMessage()}\n";
        }
    }

    public function down(): void {}
};
