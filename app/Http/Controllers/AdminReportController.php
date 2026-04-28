<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\DailyTarget;
use App\Models\Lead;
use App\Models\User;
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

    /**
     * Per-user performance report: clients count, Added count, revenue (NPR),
     * progress vs monthly target.
     */
    public function userReport(Request $request): JsonResponse
    {
        $users = User::query()->orderBy('name')->get(['id', 'name', 'email', 'role', 'monthly_target']);

        $rows = $users->map(function (User $u) {
            $owned = Client::where('assigned_user_id', $u->id)->get();
            $added = $owned->where('status', 'Added');
            $revenue = $added->sum(fn ($c) =>
                (float) $c->total_sale_value + (float) $c->expected_annual_revenue + (float) $c->projected_sales
            );
            $target = (float) ($u->monthly_target ?? 0);

            return [
                'id'              => $u->id,
                'name'            => $u->name,
                'email'           => $u->email,
                'role'            => $u->role?->value,
                'clients_total'   => $owned->count(),
                'clients_added'   => $added->count(),
                'clients_inprog'  => $owned->where('status', 'In-Progress')->count(),
                'clients_new'     => $owned->where('status', 'New')->count(),
                'revenue_npr'     => round($revenue, 2),
                'monthly_target'  => $target,
                'progress_pct'    => $target > 0 ? round(($revenue / $target) * 100, 1) : null,
            ];
        })->values();

        $totals = [
            'users'           => $users->count(),
            'clients_total'   => (int) $rows->sum('clients_total'),
            'clients_added'   => (int) $rows->sum('clients_added'),
            'revenue_npr'     => round((float) $rows->sum('revenue_npr'), 2),
            'monthly_target'  => round((float) $rows->sum('monthly_target'), 2),
        ];

        return response()->json(['rows' => $rows, 'totals' => $totals]);
    }
}
