<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\LeadBin;
use App\Support\DatabaseCopy;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Deletes a run of leads only if they are exactly the ones described, and after a backup of the whole database. */
class DeleteLeads extends Command
{
    protected $signature = 'crm:delete-leads {from : First id} {to : Last id} {--expect= : How many there must be} {--name=} {--source=} {--status=} {--created= : The day, Nepal time} {--go : Delete. Without it, only say what would happen}';

    protected $description = 'Delete leads by id, if their number and details are exactly as said';

    public function handle(LeadBin $bin, DatabaseCopy $copy): int
    {
        $range = fn () => Lead::query()->whereBetween('id', [(int) $this->argument('from'), (int) $this->argument('to')]);
        $q = $range();
        foreach (['name', 'source', 'status'] as $k) {
            $q->when($this->option($k) !== null, fn ($x) => $x->where($k, $this->option($k)));
        }
        if ($this->option('created') !== null) {
            $day = Carbon::parse($this->option('created'), (string) config('services.packrs.timezone', 'Asia/Kathmandu'))->startOfDay();
            $q->where('created_at', '>=', $day->copy()->utc())->where('created_at', '<', $day->copy()->addDay()->utc());
        }
        $ids = $q->pluck('id')->all();
        $in = $range()->count();
        $expect = (int) $this->option('expect');
        $this->line("Leads {$this->argument('from')} to {$this->argument('to')}: {$in} there, ".count($ids)." as described, {$expect} expected.");
        if ($expect < 1 || count($ids) !== $expect || $in !== $expect) {
            $this->warn('The numbers do not agree. Nothing was deleted.');

            return self::FAILURE;
        }
        if (! $this->option('go')) {
            $this->line('They agree. Add --go to delete.');

            return self::SUCCESS;
        }
        $before = Lead::query()->count();
        $b = $copy->make('before-deleting-leads');
        if (($b['rows']['leads'] ?? 0) !== $before) {
            $this->warn('The backup does not hold every lead. Nothing was deleted.');

            return self::FAILURE;
        }
        $this->line('Backup whole: '.basename($b['path']).', '.number_format($b['bytes'] / 1024).' KB, '.count($b['rows'])." tables, {$b['rows']['leads']} leads.");
        $n = $bin->delete($ids);
        $this->line("Deleted {$n}. Leads before {$before}, now ".Lead::query()->count().'.');

        return self::SUCCESS;
    }
}
