<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Services\LeadSites;
use App\Support\VendorMatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Puts right shops that came in before vendors were compared by more than their number. Nothing is deleted and nobody is messaged. */
final class FoundLeadsController extends Controller
{
    /** What is wrong, changing nothing. */
    public function show(): JsonResponse
    {
        return response()->json($this->look());
    }

    /** Set vendors aside, or put the one who asks down as who imported. */
    public function fix(Request $request): JsonResponse
    {
        $data = $request->validate(['what' => 'required|in:vendors,importer', 'ids' => 'required_if:what,vendors|array|max:5000', 'ids.*' => 'integer']);
        $by = $request->user()?->id;
        $done = 0;
        if ($data['what'] === 'importer') {
            $done = $this->importedByNobody()->toBase()->update(['created_by' => $by]);
        } else {
            // Only what was shown, and only if it still holds.
            $sure = collect($this->look()['vendors'])->whereIn('id', $data['ids'])->keyBy('id');
            DB::transaction(function () use ($sure, $by, &$done) {
                foreach (self::untouched()->whereKey($sure->keys()->all())->lockForUpdate()->get() as $lead) {
                    Lead::withoutEvents(fn () => $lead->update(['status' => LeadStatus::Dormant]));
                    LeadActivity::create(['lead_id' => $lead->id, 'user_id' => $by, 'type' => 'status_changed', 'field' => 'status', 'from_value' => 'new', 'to_value' => mb_substr("dormant: a vendor already, same {$sure[$lead->id]['by']} as {$sure[$lead->id]['vendor']}", 0, 255), 'created_at' => now()]);
                    $done++;
                }
            });
        }

        return response()->json(['done' => $done] + $this->look());
    }

    /** Shops we found that nobody has worked on. */
    private static function untouched(): Builder
    {
        return Lead::query()->whereNotNull('scrape_keyword')->where('status', LeadStatus::New->value)->whereNull('assigned_to');
    }

    private function importedByNobody(): Builder
    {
        return Lead::query()->whereNotNull('scrape_keyword')->whereNull('created_by')->where(fn ($q) => $q->where('scrape_keyword', 'import')->orWhere('raw_scraped_payload', 'like', '%evidence_url%'));
    }

    /** @return array{vendors:array, maybe:array, twins:array, unnamed:array, no_importer:int} */
    private function look(): array
    {
        $match = new VendorMatch;
        $out = ['vendors' => [], 'maybe' => [], 'twins' => [], 'unnamed' => []];
        $first = [];
        foreach (self::untouched()->select(['id', 'name', 'phone', 'email', 'source', 'source_handle', 'profile_url', 'bio_link', 'site_facts'])->lazyById(500) as $lead) {
            $row = ['id' => $lead->id, 'name' => $lead->name];
            if (($same = $match->ofLead($lead)) !== null) {
                $out[$same['by'] === 'name' ? 'maybe' : 'vendors'][] = $row + $same;
                continue;
            }
            if (! LeadSites::named($lead)) {
                $out['unnamed'][] = $row + ['phone' => $lead->phone];
            }
            if (($host = LeadSites::host($lead->bio_link)) !== null) {
                isset($first[$host]) ? $out['twins'][] = $row + ['of' => $first[$host], 'by' => $host] : $first[$host] = $row;
            }
        }

        return $out + ['no_importer' => $this->importedByNobody()->count()];
    }
}
