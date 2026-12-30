<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ScrapeJob;
use App\Services\LeadSearches;
use App\Services\LeadSites;
use App\Services\ScraperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class ScraperController extends Controller
{
    /**
     * Poll the status of one or more dispatched scrapes.
     * GET /api/scrape/jobs?ids=uuid1,uuid2,...
     */
    public function jobs(Request $request): JsonResponse
    {
        $ids = array_filter(array_map('trim', explode(',', (string) $request->query('ids', ''))));
        if (!$ids) return response()->json(['jobs' => []]);

        $rows = ScrapeJob::whereIn('job_id', array_slice($ids, 0, 50))->get([
            'job_id', 'source', 'keyword', 'location', 'status',
            'started_at', 'finished_at',
            'created_leads', 'duplicate_leads', 'skipped_leads', 'error',
        ]);

        return response()->json(['jobs' => $rows]);
    }

    public function dispatch(Request $request, LeadSearches $searches): JsonResponse
    {
        if (!$request->user()->hasPermission('dispatch_scraper')) {
            abort(403, 'You do not have permission to dispatch scrapes.');
        }

        $data = $request->validate([
            'source'   => 'required|in:' . implode(',', ScraperService::SOURCES),
            'keyword'  => 'required|string|max:120',
            'location' => 'nullable|string|max:120',
            'count'    => 'nullable|integer|min:1|max:'.LeadSearches::MOST,
            'wants'    => 'sometimes|array',
            'wants.*'  => Rule::in(LeadSites::WANTS),
        ]);

        try {
            $job = $searches->start($data['source'], $data['keyword'], $data['location'] ?? null, (int) ($data['count'] ?? 20), $request->user()->id, wants: array_values(array_unique($data['wants'] ?? [])));
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        abort_if($job->status === ScrapeJob::STATUS_FAILED, 422, (string) $job->error);

        return response()->json(['job_id' => $job->job_id, 'status' => $job->status], 202);
    }

    /** POST /scrape/sites: read shops' own websites from here. Typed addresses, or every lead's with `all`. */
    public function sites(Request $request, LeadSites $sites): JsonResponse
    {
        abort_unless($request->user()->hasPermission('dispatch_scraper'), 403, 'You do not have permission to dispatch scrapes.');
        $data = $request->validate([
            'all' => 'sometimes|boolean',
            'sites' => 'required_unless:all,true,1|nullable|string|max:20000',
            'wants' => 'required|array|min:1',
            'wants.*' => Rule::in(LeadSites::WANTS),
        ]);
        $wants = array_values(array_unique($data['wants']));
        if ($request->boolean('all')) {
            return response()->json(['added' => 0, 'again' => $sites->askAll($wants), 'left_out' => 0], 202);
        }
        $list = array_values(array_filter(preg_split('/[\s,;]+/', (string) $data['sites'])));
        abort_if(count($list) > 200, 422, 'Up to 200 websites at a time.');

        return response()->json($sites->ask($list, $wants, $request->user()->id), 202);
    }
}
