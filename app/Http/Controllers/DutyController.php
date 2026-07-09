<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DutySession;
use App\Models\LocationPing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Staff duty lifecycle: manual on/off-duty toggle from the mobile app plus
 * the GPS breadcrumb pings recorded while a session is open.
 */
class DutyController extends Controller
{
    /** Current duty status for the authenticated user (mobile app home). */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();
        $open = $user->openDutySession();

        $todayVisits = $user->clientVisits()
            ->where('checkin_at', '>=', now()->startOfDay())
            ->count();

        $todaySeconds = $user->dutySessions()
            ->where('started_at', '>=', now()->startOfDay())
            ->get()
            ->sum(fn (DutySession $s) => ($s->ended_at ?? now())->diffInSeconds($s->started_at) * -1);

        return response()->json([
            'on_duty'             => (bool) $open,
            'session'             => $open,
            'today_visits'        => $todayVisits,
            'today_duty_seconds'  => abs((int) $todaySeconds),
            'server_time'         => now()->toIso8601String(),
        ]);
    }

    /** Go on duty. Idempotent: returns the already-open session if any. */
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $user = $request->user();

        if ($open = $user->openDutySession()) {
            return response()->json($open);
        }

        $session = DutySession::create([
            'user_id'         => $user->id,
            'started_at'      => now(),
            'start_latitude'  => $data['latitude'] ?? null,
            'start_longitude' => $data['longitude'] ?? null,
        ]);

        if (isset($data['latitude'], $data['longitude'])) {
            LocationPing::create([
                'user_id'         => $user->id,
                'duty_session_id' => $session->id,
                'latitude'        => $data['latitude'],
                'longitude'       => $data['longitude'],
                'recorded_at'     => now(),
            ]);
        }

        return response()->json($session, 201);
    }

    /**
     * Record GPS breadcrumbs for the open session. Accepts a batch so the app
     * can buffer pings offline and flush them when connectivity returns.
     */
    public function ping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pings'               => 'required|array|min:1|max:500',
            'pings.*.latitude'    => 'required|numeric|between:-90,90',
            'pings.*.longitude'   => 'required|numeric|between:-180,180',
            'pings.*.accuracy'    => 'nullable|numeric|min:0',
            'pings.*.recorded_at' => 'nullable|date',
        ]);

        $user = $request->user();
        $session = $user->openDutySession();
        abort_unless($session, 409, 'Not on duty — start a duty session first.');

        $now = now();
        $rows = collect($data['pings'])->map(fn (array $p) => [
            'user_id'         => $user->id,
            'duty_session_id' => $session->id,
            'latitude'        => $p['latitude'],
            'longitude'       => $p['longitude'],
            'accuracy'        => $p['accuracy'] ?? null,
            'recorded_at'     => isset($p['recorded_at']) ? \Carbon\Carbon::parse($p['recorded_at']) : $now,
            'created_at'      => $now,
            'updated_at'      => $now,
        ])->all();

        LocationPing::insert($rows);

        return response()->json(['ok' => true, 'stored' => count($rows)]);
    }

    /** Go off duty, closing the open session. */
    public function end(Request $request): JsonResponse
    {
        $data = $request->validate([
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $user = $request->user();
        $session = $user->openDutySession();
        abort_unless($session, 409, 'No open duty session.');

        $session->update([
            'ended_at'      => now(),
            'end_latitude'  => $data['latitude'] ?? null,
            'end_longitude' => $data['longitude'] ?? null,
        ]);

        return response()->json($session->fresh());
    }
}
