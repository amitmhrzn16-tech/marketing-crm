<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DailyTarget;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReportController extends Controller
{
    /**
     * Retention Cost vs. Revenue, aggregated at the lead level and in totals.
     */
    public function retentionVsRevenue(Request $request): JsonResponse
    {
        $q = Lead::query()
            ->select('id', 'name', 'revenue_earned', 'retention_cost', 'total_parcels', 'status');

        if ($from = $request->date('from')) $q->where('created_at', '>=', $from);
        if ($to   = $request->date('to'))   $q->where('created_at', '<=', $to);

        $rows = $q->get()->map(fn (Lead $l) => [
            'id'              => $l->id,
            'name'            => $l->name,
            'revenue'         => (float) $l->revenue_earned,
            'retention_cost'  => (float) $l->retention_cost,
            'profit'          => (float) $l->revenue_earned - (float) $l->retention_cost,
            'profit_margin'   => round($l->profit_margin, 2),
            'parcels'         => $l->total_parcels,
            'status'          => $l->status?->value,
        ]);

        return response()->json([
            'rows'    => $rows,
            'totals'  => [
                'revenue'        => round($rows->sum('revenue'), 2),
                'retention_cost' => round($rows->sum('retention_cost'), 2),
                'profit'         => round($rows->sum('profit'), 2),
            ],
        ]);
    }

    public function setTarget(Request $request): JsonResponse
    {
        $data = $request->validate([
            'creator_id'         => 'required|exists:users,id',
            'target_date'        => 'required|date',
            'platform'           => 'required|string|max:32',
            'target_reach'       => 'integer|min:0',
            'target_posts'       => 'integer|min:0',
            'target_conversions' => 'integer|min:0',
            'notes'              => 'nullable|string',
        ]);

        $target = DailyTarget::updateOrCreate(
            [
                'creator_id'  => $data['creator_id'],
                'target_date' => $data['target_date'],
                'platform'    => $data['platform'],
            ],
            [...$data, 'set_by' => $request->user()->id],
        );

        return response()->json($target, 201);
    }
}
