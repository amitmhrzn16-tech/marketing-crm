<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ScrapeJob;
use App\Services\ScraperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScraperController extends Controller
{
    public function dispatch(Request $request, ScraperService $svc): JsonResponse
    {
        $data = $request->validate([
            'source'  => 'required|in:' . implode(',', ScraperService::SOURCES),
            'keyword' => 'required|string|max:120',
        ]);

        $jobId = $svc->dispatch($data['source'], $data['keyword'], $request->user()->id);

        return response()->json(['job_id' => $jobId, 'status' => 'queued'], 202);
    }

    public function jobs(Request $request): JsonResponse
    {
        $ids = array_filter(array_map('trim', explode(',', (string) $request->query('ids', ''))));
        if (empty($ids)) {
            return response()->json(['jobs' => []]);
        }

        $jobs = ScrapeJob::query()
            ->whereIn('id', array_slice($ids, 0, 100))
            ->get()
            ->map(fn (ScrapeJob $j) => [
                'job_id'           => $j->id,
                'source'           => $j->source,
                'keyword'          => $j->keyword,
                'status'           => $j->status,
                'started_at'       => $j->started_at?->toIso8601String(),
                'finished_at'      => $j->finished_at?->toIso8601String(),
                'records_fetched'  => $j->records_fetched,
                'created_leads'    => $j->created_leads,
                'duplicate_leads'  => $j->duplicate_leads,
                'skipped_leads'    => $j->skipped_leads,
                'error'            => $j->error,
            ]);

        return response()->json(['jobs' => $jobs]);
    }
}
