<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadSearch;
use App\Models\LeadSearchSetting;
use App\Models\ScrapeJob;
use App\Services\ApifyRefused;
use App\Services\ApifyService;
use App\Services\LeadSearches;
use App\Services\LeadSites;
use App\Services\ScraperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Leads > Lead search: search now, the schedule, and for admins the key and the limit. */
class LeadSearchController extends Controller
{
    /** GET /lead-searches */
    public function index(Request $request): JsonResponse
    {
        $s = LeadSearchSetting::row();

        return response()->json([
            'key_set' => LeadSearchSetting::key() !== '',
            'on' => $s->on, 'month_limit_usd' => $s->month_limit_usd, 'spent_usd' => LeadSearches::spent(),
            'searches' => LeadSearch::query()->orderBy('id')->get()->map(fn (LeadSearch $x) => $x->only(['id', 'source', 'keyword', 'location', 'count', 'every', 'on', 'next_at', 'wants']) + ['most_usd' => LeadSearches::most($x->source, $x->count)]),
            'runs' => ScrapeJob::query()->whereNull('kind')->latest('id')->limit(20)->get(['job_id', 'source', 'keyword', 'location', 'status', 'started_at', 'finished_at', 'created_leads', 'duplicate_leads', 'skipped_leads', 'error', 'lead_search_id', 'spent_usd', 'max_usd', 'created_at']),
            'most_usd' => collect(ScraperService::SOURCES)->mapWithKeys(fn ($x) => [$x => collect([10, 20, 50, 100])->mapWithKeys(fn ($n) => [$n => LeadSearches::most($x, $n)])]),
            'wants' => LeadSites::WANTS,
            'sites' => ['waiting' => Lead::query()->whereNotNull('site_asked_at')->whereNull('site_read_at')->count(), 'read' => Lead::query()->whereNotNull('site_read_at')->count(), 'unasked' => LeadSites::unasked()->count()],
            'may_search' => $request->user()->hasPermission('dispatch_scraper'),
        ]);
    }

    /** POST /admin/lead-searches */
    public function store(Request $request): JsonResponse
    {
        $search = new LeadSearch($request->validate($this->rules(true)) + ['created_by' => $request->user()->id]);
        $search->next_at = $search->after(now());
        $search->save();

        return $this->index($request);
    }

    /** PATCH /admin/lead-searches/{search} */
    public function update(Request $request, LeadSearch $search): JsonResponse
    {
        $search->fill($request->validate($this->rules(false)));
        // Switched on again, or another rhythm: from now, never at once.
        if ($search->isDirty('every') || ($search->isDirty('on') && $search->on)) {
            $search->next_at = $search->after(now());
        }
        $search->save();

        return $this->index($request);
    }

    /** DELETE /admin/lead-searches/{search} */
    public function destroy(Request $request, LeadSearch $search): JsonResponse
    {
        $search->delete();

        return $this->index($request);
    }

    /** PATCH /admin/lead-search: the limit and the switch. */
    public function settings(Request $request): JsonResponse
    {
        $s = LeadSearchSetting::row();
        $s->fill($request->validate(['month_limit_usd' => ['numeric', 'min:0', 'max:500'], 'on' => ['boolean']]));
        if ($s->on && $s->isDirty('on')) {
            $missing = match (true) {
                LeadSearchSetting::key() === '' => "Enter Apify's key first.",
                $s->month_limit_usd === null => 'Set the most to spend in a month first.',
                LeadSearch::query()->where('on', true)->doesntExist() => 'Add a search first, with how often it runs.',
                default => null,
            };
            abort_if($missing !== null, 422, (string) $missing);
            // Off for a while: nothing that was missed runs at once.
            LeadSearch::query()->where('on', true)->where('next_at', '<=', now())->get()->each(fn (LeadSearch $x) => $x->update(['next_at' => $x->after(now())]));
        }
        $s->save();

        return $this->index($request);
    }

    /** PUT /admin/lead-search/key: tried at Apify, then kept locked. It is never shown again. */
    public function key(Request $request, ApifyService $apify): JsonResponse
    {
        $key = trim($request->validate(['key' => ['required', 'string', 'max:200']])['key']);
        try {
            $account = $apify->account($key);
        } catch (ApifyRefused) {
            abort(422, 'Apify refused this key. Copy it again from Apify, Settings, API & Integrations.');
        } catch (\Throwable) {
            abort(502, 'Apify did not answer. The key was not kept. Try again in a minute.');
        }
        LeadSearchSetting::row()->update(['apify_key' => $key]);

        return response()->json(['account' => $account] + $this->index($request)->getData(true));
    }

    /** DELETE /admin/lead-search/key */
    public function forget(Request $request): JsonResponse
    {
        LeadSearchSetting::row()->update(['apify_key' => null, 'on' => false]);

        return $this->index($request);
    }

    private function rules(bool $new): array
    {
        $r = $new ? 'required' : 'sometimes';

        return ['source' => [$r, Rule::in(LeadSearch::SOURCES)], 'keyword' => [$r, 'string', 'max:120'], 'location' => [$r, 'string', 'max:120'],
            'count' => [$r, 'integer', 'min:1', 'max:'.LeadSearches::MOST], 'every' => [$r, Rule::in(LeadSearch::EVERY)], 'on' => ['sometimes', 'boolean'], 'wants' => ['sometimes', 'array'], 'wants.*' => [Rule::in(LeadSites::WANTS)]];
    }
}
