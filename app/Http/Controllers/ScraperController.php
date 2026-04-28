<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ScrapeJob;
use App\Services\ScraperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function dispatch(Request $request, ScraperService $svc): JsonResponse
    {
        if (!$request->user()->hasPermission('dispatch_scraper')) {
            abort(403, 'You do not have permission to dispatch scrapes.');
        }

        $data = $request->validate([
            'source'   => 'required|in:' . implode(',', ScraperService::SOURCES),
            'keyword'  => 'required|string|max:120',
            'location' => 'nullable|string|max:120',
        ]);

        $jobId = $svc->dispatch(
            $data['source'],
            $data['keyword'],
            $request->user()->id,
            $data['location'] ?? null,
        );

        return response()->json(['job_id' => $jobId, 'status' => 'queued'], 202);
    }
}
