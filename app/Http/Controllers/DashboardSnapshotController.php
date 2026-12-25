<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardSnapshotController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // From config, not env(): once `artisan optimize` has cached the config, env() is empty here.
        // Without a token set, nobody gets in: the answer names leads.
        $expected = (string) config('services.dashboard.token');
        if ($expected === '' || ! hash_equals($expected, (string) $request->bearerToken())) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $kpis = [];
        $tasks = [];
        $activity = [];
        $health = 'green';
        $weekAgo = Carbon::now()->subDays(7);
        $dayAgo = Carbon::now()->subDay();

        if (Schema::hasTable('leads')) {
            $bySource = DB::table('leads')
                ->select('source', DB::raw('count(*) as c'))
                ->groupBy('source')
                ->orderByDesc('c')
                ->limit(5)
                ->get();
            foreach ($bySource as $row) {
                $kpis[] = [
                    'label' => 'Leads · '.($row->source ?: 'unknown'),
                    'value' => (int) $row->c,
                    'unit' => null,
                ];
            }

            $convertedWeek = DB::table('leads')
                ->where('converted_at', '>=', $weekAgo)
                ->count();
            $kpis[] = ['label' => 'Conversions (7d)', 'value' => $convertedWeek, 'unit' => null];

            $unassigned = DB::table('leads')
                ->whereNull('assigned_to')
                ->orderByDesc('created_at')
                ->limit(15)
                ->get();
            foreach ($unassigned as $l) {
                $tasks[] = [
                    'id' => 'lead:'.$l->id,
                    'title' => 'Unassigned lead — '.($l->name ?? $l->email ?? '#'.$l->id),
                    'priority' => 'high',
                    'due_at' => null,
                    'source_url' => '/leads/'.$l->id,
                ];
            }
        }

        if (Schema::hasTable('content_schedules')) {
            $scheduled = DB::table('content_schedules')
                ->where('scheduled_date', '>=', Carbon::today())
                ->count();
            $publishedWeek = DB::table('content_schedules')
                ->where('status', 'published')
                ->where('updated_at', '>=', $weekAgo)
                ->count();
            $kpis[] = ['label' => 'Scheduled Content', 'value' => $scheduled, 'unit' => null];
            $kpis[] = ['label' => 'Published (7d)', 'value' => $publishedWeek, 'unit' => null];

            if (Schema::hasColumn('content_schedules', 'approval_status')) {
                $pendingApproval = DB::table('content_schedules')
                    ->where('approval_status', 'pending')
                    ->orderByDesc('created_at')
                    ->limit(10)
                    ->get();
                foreach ($pendingApproval as $cs) {
                    $tasks[] = [
                        'id' => 'content:'.$cs->id,
                        'title' => 'Pending approval: '.($cs->title ?? '#'.$cs->id),
                        'priority' => 'normal',
                        'due_at' => $cs->scheduled_date,
                        'source_url' => '/content/'.$cs->id,
                    ];
                }
            }
        }

        if (Schema::hasTable('automation_trigger_logs')) {
            $fired24 = DB::table('automation_trigger_logs')
                ->where('created_at', '>=', $dayAgo)
                ->count();
            $kpis[] = ['label' => 'Triggers Fired (24h)', 'value' => $fired24, 'unit' => null];

            if (Schema::hasColumn('automation_trigger_logs', 'status')) {
                $failed = DB::table('automation_trigger_logs')
                    ->where('status', 'failed')
                    ->where('created_at', '>=', $dayAgo)
                    ->count();
                $kpis[] = ['label' => 'Failed Triggers (24h)', 'value' => $failed, 'unit' => null];

                if ($failed > 0) {
                    $tasks[] = [
                        'id' => 'failed-triggers',
                        'title' => "{$failed} automation triggers failed (24h)",
                        'priority' => 'urgent',
                        'due_at' => null,
                        'source_url' => '/automation/logs?status=failed',
                    ];
                }
            }

            $recentLogs = DB::table('automation_trigger_logs')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get();
            foreach ($recentLogs as $log) {
                $activity[] = [
                    'ts' => $log->created_at,
                    'verb' => 'trigger '.($log->status ?? 'fired'),
                    'object' => 'trigger #'.($log->automation_trigger_id ?? '?'),
                    'actor' => null,
                ];
            }
        }

        if (Schema::hasTable('client_activities')) {
            $recent = DB::table('client_activities')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get();
            foreach ($recent as $act) {
                $activity[] = [
                    'ts' => $act->created_at,
                    'verb' => $act->type ?? $act->action ?? 'updated',
                    'object' => 'client #'.($act->client_id ?? '?'),
                    'actor' => null,
                ];
            }
        }

        $urgent = collect($tasks)->where('priority', 'urgent')->count();
        if ($urgent > 0) {
            $health = 'red';
        } elseif (count($tasks) > 10) {
            $health = 'yellow';
        }

        return response()->json([
            'health' => $health,
            'kpis' => $kpis,
            'open_tasks' => $tasks,
            'recent_activity' => $activity,
        ]);
    }
}
