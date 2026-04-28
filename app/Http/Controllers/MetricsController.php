<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ContentSchedule;
use App\Services\ContentMetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MetricsController extends Controller
{
    public function sync(Request $request, ContentSchedule $schedule, ContentMetricsService $svc): JsonResponse
    {
        abort_if(
            $schedule->creator_id !== $request->user()->id && !$request->user()->hasRole(\App\Enums\UserRole::Admin),
            403,
        );

        $result = $svc->sync($schedule);
        return response()->json([
            ...$result,
            'performance_percent' => round($schedule->performancePercent(), 2),
            'schedule'            => $schedule->fresh(),
        ], $result['ok'] ? 200 : 422);
    }
}
