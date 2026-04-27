<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\ContentSchedule;
use App\Models\CreatorTodo;
use App\Models\DailyTarget;
use App\Models\MediaVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;

class ContentController extends Controller
{
    public function calendar(Request $request): JsonResponse
    {
        $user = $request->user();
        $from = $request->date('from') ?? now()->startOfWeek();
        $to   = $request->date('to')   ?? now()->endOfWeek();

        $schedules = ContentSchedule::query()
            ->where('creator_id', $user->id)
            ->whereBetween('scheduled_date', [$from, $to])
            ->with('media:id,file_name,kind,thumbnail_path')
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->get();

        $targets = DailyTarget::query()
            ->where('creator_id', $user->id)
            ->whereBetween('target_date', [$from, $to])
            ->get();

        return response()->json([
            'from'      => $from->toDateString(),
            'to'        => $to->toDateString(),
            'schedules' => $schedules,
            'targets'   => $targets,
        ]);
    }

    public function storeSchedule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'nullable|date_format:H:i',
            'platform'       => 'required|string|max:32',
            'title'          => 'required|string|max:255',
            'caption'        => 'nullable|string',
            'hashtags'       => 'array',
            'media_id'       => 'nullable|exists:media_vault,id',
            'status'         => ['sometimes', new Enum(ContentStatus::class)],
        ]);

        $schedule = ContentSchedule::create([
            ...$data,
            'creator_id' => $request->user()->id,
            'status'     => $data['status'] ?? ContentStatus::Planned->value,
        ]);

        return response()->json($schedule, 201);
    }

    public function todos(Request $request): JsonResponse
    {
        $date = $request->date('date') ?? now()->startOfDay();

        $todos = CreatorTodo::query()
            ->where('creator_id', $request->user()->id)
            ->whereDate('todo_date', $date)
            ->orderBy('is_done')
            ->orderBy('id')
            ->get();

        return response()->json(['date' => $date->toDateString(), 'todos' => $todos]);
    }

    public function toggleTodo(Request $request, CreatorTodo $todo): JsonResponse
    {
        abort_if($todo->creator_id !== $request->user()->id, 403);
        $todo->update([
            'is_done' => !$todo->is_done,
            'done_at' => !$todo->is_done ? now() : null,
        ]);
        return response()->json($todo);
    }

    public function mediaIndex(Request $request): JsonResponse
    {
        return response()->json(
            MediaVault::query()
                ->where('uploaded_by', $request->user()->id)
                ->when($request->string('kind')->toString(), fn ($q, $k) => $q->where('kind', $k))
                ->latest()
                ->paginate(30)
        );
    }
}
