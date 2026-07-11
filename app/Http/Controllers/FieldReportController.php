<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientVisit;
use App\Models\DutySession;
use App\Models\LocationPing;
use App\Models\User;
use App\Models\VisitOutcome;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Field-work reporting: per-staff and per-client rollups of visits, duty
 * hours and distance, with Excel/PDF export. Response shape follows the
 * existing AdminReportController convention: ['rows' => ..., 'totals' => ...].
 */
class FieldReportController extends Controller
{
    /* ---------------------------------------------------------------------
     | Staff report
     * -------------------------------------------------------------------*/

    public function staff(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $rows = $this->staffRows($from, $to);

        return response()->json([
            'rows'   => $rows,
            'totals' => $this->staffTotals($rows),
        ]);
    }

    /** Per-staff detail: visit log + duty sessions for the range. */
    public function staffDetail(Request $request, User $user): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $visits = ClientVisit::with(['client:id,name,address,latitude,longitude', 'photos'])
            ->where('user_id', $user->id)
            ->whereBetween('checkin_at', [$from, $to])
            ->orderByDesc('checkin_at')
            ->get();

        $sessions = DutySession::where('user_id', $user->id)
            ->whereBetween('started_at', [$from, $to])
            ->orderByDesc('started_at')
            ->get();

        $row = $this->staffRows($from, $to, $user->id)->first();

        return response()->json([
            'user'     => $user->only(['id', 'name', 'email', 'role', 'avatar_url']),
            'summary'  => $row,
            'visits'   => $visits,
            'sessions' => $sessions,
        ]);
    }

    public function staffExport(Request $request)
    {
        [$from, $to] = $this->range($request);
        $rows   = $this->staffRows($from, $to);
        $totals = $this->staffTotals($rows);

        $outcomes = VisitOutcome::orderBy('sort_order')->get(['value', 'label']);
        $headers = array_merge(
            ['Staff', 'Email', 'Clients assigned', 'Clients visited', 'Visits', 'Completed'],
            $outcomes->pluck('label')->all(),
            ['Follow-ups set', 'Duty hours', 'Distance (km)'],
        );
        $cells = $rows->map(fn ($r) => array_merge(
            [
                $r['name'], $r['email'], $r['clients_assigned'], $r['clients_visited'],
                $r['visits_total'], $r['visits_completed'],
            ],
            $outcomes->map(fn ($o) => $r['outcomes'][$o->value] ?? 0)->all(),
            [$r['follow_ups_set'], $r['duty_hours'], $r['distance_km']],
        ))->all();

        $title = 'Staff field report ' . $from->toDateString() . ' to ' . $to->toDateString();

        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('reports.table-pdf', [
                'title'   => $title,
                'headers' => $headers,
                'cells'   => $cells,
                'totals'  => $totals,
            ])->setPaper('a4', 'landscape')->download('staff-report.pdf');
        }

        return $this->xlsx('staff-report.xlsx', $title, $headers, $cells);
    }

    private function staffRows(CarbonInterface $from, CarbonInterface $to, ?int $onlyUserId = null): Collection
    {
        $users = User::query()
            ->whereIn('role', [UserRole::Admin->value, UserRole::SalesMarketing->value])
            ->when($onlyUserId, fn ($q) => $q->where('id', $onlyUserId))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'avatar_url']);

        $outcomeValues = $this->outcomeValues();

        return $users->map(function (User $u) use ($from, $to, $outcomeValues) {
            $visits = ClientVisit::where('user_id', $u->id)
                ->whereBetween('checkin_at', [$from, $to])
                ->get();

            $sessions = DutySession::where('user_id', $u->id)
                ->whereBetween('started_at', [$from, $to])
                ->get();
            $dutySeconds = $sessions->sum(
                fn (DutySession $s) => abs(($s->ended_at ?? now())->diffInSeconds($s->started_at))
            );

            $pings = LocationPing::where('user_id', $u->id)
                ->whereBetween('recorded_at', [$from, $to])
                ->orderBy('recorded_at')
                ->get(['latitude', 'longitude']);
            $distance = 0;
            for ($i = 1; $i < $pings->count(); $i++) {
                $distance += ClientVisit::distanceMeters(
                    (float) $pings[$i - 1]->latitude, (float) $pings[$i - 1]->longitude,
                    (float) $pings[$i]->latitude, (float) $pings[$i]->longitude,
                );
            }

            $byOutcome = $visits->whereNotNull('outcome')->countBy('outcome');

            return [
                'id'               => $u->id,
                'name'             => $u->name,
                'email'            => $u->email,
                'role'             => $u->role?->value,
                'clients_assigned' => Client::where('assigned_user_id', $u->id)->count(),
                'clients_visited'  => $visits->pluck('client_id')->unique()->count(),
                'visits_total'     => $visits->count(),
                'visits_completed' => $visits->whereNotNull('checkout_at')->count(),
                'outcomes'         => $outcomeValues
                    ->mapWithKeys(fn (string $v) => [$v => (int) ($byOutcome[$v] ?? 0)])
                    ->all(),
                'follow_ups_set'   => $visits->whereNotNull('next_follow_up_at')->count(),
                'duty_sessions'    => $sessions->count(),
                'duty_hours'       => round($dutySeconds / 3600, 1),
                'distance_km'      => round($distance / 1000, 1),
            ];
        })->values();
    }

    private function staffTotals(Collection $rows): array
    {
        return [
            'staff'            => $rows->count(),
            'visits_total'     => (int) $rows->sum('visits_total'),
            'visits_completed' => (int) $rows->sum('visits_completed'),
            'clients_visited'  => (int) $rows->sum('clients_visited'),
            'duty_hours'       => round((float) $rows->sum('duty_hours'), 1),
            'distance_km'      => round((float) $rows->sum('distance_km'), 1),
        ];
    }

    /**
     * The authenticated user's own field summary — powers the staff-facing
     * analytics on the Field Work screen (staff see only their own data).
     */
    public function me(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        return response()->json([
            'from'    => $from->toDateString(),
            'to'      => $to->toDateString(),
            'summary' => $this->staffRows($from, $to, $request->user()->id)->first(),
        ]);
    }

    /* ---------------------------------------------------------------------
     | Client report
     * -------------------------------------------------------------------*/

    public function clients(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $rows = $this->clientRows($from, $to);

        return response()->json([
            'rows'   => $rows,
            'totals' => [
                'clients'          => $rows->count(),
                'visits_total'     => (int) $rows->sum('visits_total'),
                'visits_completed' => (int) $rows->sum('visits_completed'),
            ],
        ]);
    }

    public function clientsExport(Request $request)
    {
        [$from, $to] = $this->range($request);
        $rows = $this->clientRows($from, $to);

        $headers = [
            'Client', 'Address', 'Latitude', 'Longitude', 'Status', 'Assigned to',
            'Visits', 'Completed', 'Visited by', 'Last visit',
            'Last check-in lat', 'Last check-in lng', 'Last outcome', 'Next follow-up',
        ];
        $cells = $rows->map(fn ($r) => [
            $r['name'], $r['address'], $r['latitude'], $r['longitude'],
            $r['status'], $r['assigned_to'],
            $r['visits_total'], $r['visits_completed'], $r['visited_by'],
            $r['last_visit_at'], $r['last_checkin_latitude'], $r['last_checkin_longitude'],
            $r['last_outcome'], $r['next_follow_up_at'],
        ])->all();

        $title = 'Client visit report ' . $from->toDateString() . ' to ' . $to->toDateString();

        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('reports.table-pdf', [
                'title'   => $title,
                'headers' => $headers,
                'cells'   => $cells,
                'totals'  => null,
            ])->setPaper('a4', 'landscape')->download('client-report.pdf');
        }

        return $this->xlsx('client-report.xlsx', $title, $headers, $cells);
    }

    private function clientRows(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $visits = ClientVisit::with(['user:id,name', 'client:id,name,address,status,assigned_user_id,latitude,longitude'])
            ->whereBetween('checkin_at', [$from, $to])
            ->get()
            ->filter(fn ($v) => $v->client !== null)
            ->groupBy('client_id');

        $assignees = User::whereIn(
            'id',
            $visits->map(fn ($g) => $g->first()->client->assigned_user_id)->filter()->unique()
        )->pluck('name', 'id');

        return $visits->map(function (Collection $group) use ($assignees) {
            $client = $group->first()->client;
            $last   = $group->sortByDesc('checkin_at')->first();

            return [
                'id'                => $client->id,
                'name'              => $client->name,
                'address'           => $client->address,
                'status'            => $client->status?->value,
                'latitude'          => $client->latitude !== null ? (float) $client->latitude : null,
                'longitude'         => $client->longitude !== null ? (float) $client->longitude : null,
                'last_checkin_latitude'  => $last->checkin_latitude !== null ? (float) $last->checkin_latitude : null,
                'last_checkin_longitude' => $last->checkin_longitude !== null ? (float) $last->checkin_longitude : null,
                'assigned_to'       => $client->assigned_user_id ? ($assignees[$client->assigned_user_id] ?? null) : null,
                'visits_total'      => $group->count(),
                'visits_completed'  => $group->whereNotNull('checkout_at')->count(),
                'visited_by'        => $group->pluck('user.name')->filter()->unique()->implode(', '),
                'last_visit_at'     => $last->checkin_at->toDateTimeString(),
                'last_outcome'      => $last->outcome,
                'next_follow_up_at' => $group->pluck('next_follow_up_at')->filter()->max()?->toDateString(),
            ];
        })->sortByDesc('visits_total')->values();
    }

    /* ---------------------------------------------------------------------
     | Helpers
     * -------------------------------------------------------------------*/

    /** Configured outcome slugs, in display order. */
    private function outcomeValues(): Collection
    {
        return VisitOutcome::orderBy('sort_order')->orderBy('id')->pluck('value');
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} */
    private function range(Request $request): array
    {
        $from = $request->date('from')?->startOfDay() ?? now()->subDays(29)->startOfDay();
        $to   = $request->date('to')?->endOfDay() ?? now()->endOfDay();

        return [$from, $to];
    }

    private function xlsx(string $filename, string $title, array $headers, array $cells)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->fromArray($headers, null, 'A3');
        $sheet->getStyle('A3:' . $sheet->getHighestColumn() . '3')->getFont()->setBold(true);
        if ($cells !== []) {
            $sheet->fromArray($cells, null, 'A4');
        }
        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
