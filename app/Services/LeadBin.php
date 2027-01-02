<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Deletes leads, after a copy of them and all that hangs on them is safely written. */
final class LeadBin
{
    private const WITH = ['lead_comments', 'lead_activities', 'lead_attachments', 'messages', 'automation_trigger_logs', 'calls', 'agent_cases', 'shop_pages', 'shop_scores'];

    /**
     * All or none. A lead that became a vendor is never deleted.
     *
     * @param array<int, int> $ids
     */
    public function delete(array $ids, ?int $by = null): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($ids, $by) {
            $leads = DB::table('leads')->whereIn('id', $ids)->lockForUpdate()->get();
            if ($leads->count() !== count($ids)) {
                throw new RuntimeException('Some of these leads are not here any more. Nothing was deleted. Refresh the page and choose again.');
            }
            $won = $leads->where('status', LeadStatus::Converted->value)->count();
            if ($won > 0) {
                throw new RuntimeException("{$won} of these became vendors, and those leads are kept. Nothing was deleted.");
            }
            $copy = ['at' => now()->toIso8601String(), 'by' => $by, 'leads' => $leads->all()];
            foreach (self::WITH as $table) {
                if (Schema::hasTable($table)) {
                    $copy[$table] = DB::table($table)->whereIn('lead_id', $ids)->get()->all();
                }
            }
            if (($copy['agent_cases'] ?? []) !== []) {
                $copy['agent_messages'] = DB::table('agent_messages')->whereIn('agent_case_id', array_column($copy['agent_cases'], 'id'))->get()->all();
            }
            $this->keep($copy, count($ids));
            $n = Lead::query()->whereKey($ids)->toBase()->delete();
            if ($n !== count($ids)) {
                throw new RuntimeException('The number deleted was not the number chosen. Nothing was deleted.');
            }
            Log::info('leads.deleted', ['count' => $n, 'by' => $by]);

            return $n;
        });
    }

    private function keep(array $copy, int $count): void
    {
        $dir = storage_path('app/private/deleted-leads');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('The copy could not be kept, so nothing was deleted.');
        }
        $path = $dir.'/'.now()->format('Y-m-d_His').'_'.$count.'_'.bin2hex(random_bytes(3)).'.json';
        $words = json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $words) !== strlen($words) || count(json_decode((string) file_get_contents($path), true)['leads'] ?? []) !== $count) {
            throw new RuntimeException('The copy could not be kept, so nothing was deleted.');
        }
        chmod($path, 0600);
    }
}
