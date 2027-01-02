<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * The first clean-up of leads 262 to 399 read the day in the wrong zone and stopped, as it should.
 * The same check again, with that put right: all 138 exactly as described, nobody worked on them,
 * and a backup of the whole database first. Otherwise nothing is deleted.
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
            // The rest of the update should not wait for this. The words go to the server's own log only.
            report($e);
            echo "\n  Stopped by an error (".class_basename($e).'). Leads now: '.\App\Models\Lead::query()->count().".\n";
        }
    }

    public function down(): void {}
};
