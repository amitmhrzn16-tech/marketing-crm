<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\ClientVisit;
use App\Models\DutySession;
use App\Models\LocationPing;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin live map: near-realtime staff positions (the SPA polls ~15s),
 * per-staff day trails and the client pin layer.
 */
class TrackingController extends Controller
{
    /**
     * One row per field-facing user: on-duty state, latest position,
     * today's visit stats and the client they're currently with.
     */
    public function live(): JsonResponse
    {
        $users = User::query()
            ->where('is_active', true)
            ->whereIn('role', [UserRole::Admin->value, UserRole::SalesMarketing->value])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'avatar_url']);

        $openSessions = DutySession::whereNull('ended_at')
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $todayStart = now()->startOfDay();

        $rows = $users->map(function (User $u) use ($openSessions, $todayStart) {
            $session = $openSessions->get($u->id);

            $lastPing = LocationPing::where('user_id', $u->id)
                ->where('recorded_at', '>=', $todayStart)
                ->latest('recorded_at')
                ->first(['latitude', 'longitude', 'accuracy', 'recorded_at']);

            $openVisit = ClientVisit::with('client:id,name')
                ->where('user_id', $u->id)
                ->whereNull('checkout_at')
                ->latest('checkin_at')
                ->first();

            return [
                'id'              => $u->id,
                'name'            => $u->name,
                'role'            => $u->role?->value,
                'avatar_url'      => $u->avatar_url,
                'on_duty'         => (bool) $session,
                'duty_started_at' => $session?->started_at?->toIso8601String(),
                'last_ping'       => $lastPing ? [
                    'latitude'    => (float) $lastPing->latitude,
                    'longitude'   => (float) $lastPing->longitude,
                    'accuracy'    => $lastPing->accuracy,
                    'recorded_at' => $lastPing->recorded_at->toIso8601String(),
                ] : null,
                'today_visits'    => ClientVisit::where('user_id', $u->id)
                    ->where('checkin_at', '>=', $todayStart)->count(),
                'current_visit'   => $openVisit ? [
                    'id'          => $openVisit->id,
                    'client_id'   => $openVisit->client_id,
                    'client_name' => $openVisit->client?->name,
                    'checkin_at'  => $openVisit->checkin_at->toIso8601String(),
                ] : null,
            ];
        })->values();

        return response()->json([
            'rows'        => $rows,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * A user's movement trail for one day: pings, duty sessions and visit
     * pins, for drawing a polyline on the map.
     */
    public function trail(Request $request, User $user): JsonResponse
    {
        $date = $request->date('date') ?? now();
        $from = $date->copy()->startOfDay();
        $to   = $date->copy()->endOfDay();

        $pings = LocationPing::where('user_id', $user->id)
            ->whereBetween('recorded_at', [$from, $to])
            ->orderBy('recorded_at')
            ->get(['latitude', 'longitude', 'accuracy', 'recorded_at']);

        $visits = ClientVisit::with('client:id,name,address')
            ->where('user_id', $user->id)
            ->whereBetween('checkin_at', [$from, $to])
            ->orderBy('checkin_at')
            ->get();

        $sessions = DutySession::where('user_id', $user->id)
            ->whereBetween('started_at', [$from, $to])
            ->orderBy('started_at')
            ->get();

        $distance = 0;
        for ($i = 1; $i < $pings->count(); $i++) {
            $distance += ClientVisit::distanceMeters(
                (float) $pings[$i - 1]->latitude, (float) $pings[$i - 1]->longitude,
                (float) $pings[$i]->latitude, (float) $pings[$i]->longitude,
            );
        }

        return response()->json([
            'user'       => $user->only(['id', 'name', 'email']),
            'date'       => $from->toDateString(),
            'pings'      => $pings,
            'visits'     => $visits,
            'sessions'   => $sessions,
            'distance_m' => $distance,
        ]);
    }

    /** Client pins layer for the map (only clients with a saved location). */
    public function clients(): JsonResponse
    {
        $clients = Client::whereNotNull('latitude')->whereNotNull('longitude')
            ->get(['id', 'name', 'address', 'status', 'latitude', 'longitude', 'assigned_user_id']);

        return response()->json(['rows' => $clients]);
    }
}
