<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Models\Client;
use App\Models\CodCashout;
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

    /**
     * What came in and what is only hoped for, never in one figure. Earned is
     * the commission on COD cash-outs, as accounting sends it. The last three
     * months, this one included.
     */
    public function growth(): JsonResponse
    {
        $from = now()->startOfMonth()->subMonths(2);
        $months = collect([0, 1, 2])->map(fn (int $i) => $from->copy()->addMonths($i)->format('Y-m'));
        $rows = CodCashout::query()->where('cashout_date', '>=', $from->toDateString())
            ->get(['cashout_date', 'commission', 'client_id'])->groupBy(fn ($c) => substr((string) $c->cashout_date, 0, 7));
        $won = LeadStatus::Converted->value;

        return response()->json([
            'earned' => $months->reverse()->values()->map(fn (string $m) => [
                'month' => $m,
                'commission' => round((float) ($rows[$m] ?? collect())->sum('commission'), 2),
                'cashouts' => ($rows[$m] ?? collect())->count(),
            ]),
            'hoped' => ['expected' => round((float) Client::sum('expected_annual_revenue') + (float) Client::sum('projected_sales'), 2)],
            'sources' => Lead::query()->where('created_at', '>=', $from)
                ->selectRaw('source, count(*) as leads, sum(case when status = ? then 1 else 0 end) as vendors', [$won])
                ->groupBy('source')->orderByDesc('leads')->get()
                ->map(fn ($r) => ['source' => $r->source ?: 'unknown', 'leads' => (int) $r->leads, 'vendors' => (int) $r->vendors]),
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
