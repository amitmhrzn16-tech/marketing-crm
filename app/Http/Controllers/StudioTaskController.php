<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Middleware\KnowVideoMaker;
use App\Models\Link;
use App\Models\StudioTask;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Ideas, scripts, captions and the study of a video. People ask here; the studio computer answers. */
class StudioTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $link = Link::named(KnowVideoMaker::NAME);

        return response()->json([
            'maker' => ['set' => (string) $link->setting('key_hash') !== '', 'seen_at' => $link->checked_at?->toIso8601String(), 'can' => $link->setting('can')],
            'tasks' => StudioTask::query()->with('asker:id,name')
                ->when($request->user()->role !== UserRole::Admin, fn ($q) => $q->where('asked_by', $request->user()->id))
                ->latest('id')->limit(40)->get()->map(fn (StudioTask $t) => $this->one($t)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(StudioTask::KINDS)]])['kind'];
        $ask = $request->validate(StudioTask::rules($kind));
        $waiting = StudioTask::query()->where('asked_by', $request->user()->id)->whereIn('state', ['waiting', 'working'])->count();
        abort_if($waiting >= 10, 422, 'Ten of yours are waiting already. Wait until one is done.');
        $task = StudioTask::create(['asked_by' => $request->user()->id, 'kind' => $kind, 'ask' => $ask, 'state' => 'waiting']);

        return response()->json($this->one($task->refresh()), 201);
    }

    public function again(Request $request, StudioTask $task): JsonResponse
    {
        $this->mine($request, $task);
        abort_unless($task->state === 'failed', 409, 'Only one that failed is tried again.');
        $task->update(['state' => 'waiting', 'word' => null]);

        return response()->json($this->one($task));
    }

    public function destroy(Request $request, StudioTask $task): JsonResponse
    {
        $this->mine($request, $task);
        $task->delete();

        return response()->json(['ok' => true]);
    }

    /** POST /video-maker/tasks/next: the studio computer takes the oldest one. */
    public function next(): JsonResponse
    {
        StudioTask::query()->where('state', 'working')->where('heard_at', '<', now()->subMinutes(StudioTask::QUIET_MINUTES))->update(['state' => 'waiting']);
        $task = StudioTask::query()->where('state', 'working')->oldest('id')->first();
        while (! $task && $first = StudioTask::query()->where('state', 'waiting')->oldest('id')->first()) {
            // Two calls at once can't both take it: only one of them changes the row.
            $took = StudioTask::query()->whereKey($first->id)->where('state', 'waiting')->update(['state' => 'working', 'heard_at' => now()]);
            $task = $took === 1 ? $first : null;
        }

        return response()->json(['task' => $task?->only(['id', 'kind', 'ask'])]);
    }

    /** POST /video-maker/tasks/{task}/done. The answer is text only; its links must be https. */
    public function done(Request $request, StudioTask $task): JsonResponse
    {
        $this->mustBeWorking($task);
        $answer = $request->validate([
            'parts' => ['required', 'array', 'min:1', 'max:40'],
            'parts.*.title' => ['required', 'string', 'max:200'],
            'parts.*.text' => ['required', 'string', 'max:8000'],
            'parts.*.video' => ['nullable', 'array:title,idea,seconds,kind'],
            'parts.*.video.title' => ['required_with:parts.*.video', 'string', 'max:120'],
            'parts.*.video.idea' => ['required_with:parts.*.video', 'string', 'max:5000'],
            'parts.*.video.seconds' => ['required_with:parts.*.video', 'integer', Rule::in(Video::SECONDS)],
            'parts.*.video.kind' => ['required_with:parts.*.video', Rule::in(Video::KINDS)],
            'links' => ['array', 'max:12'],
            'links.*.name' => ['required', 'string', 'max:120'],
            'links.*.url' => ['required', 'url:https', 'max:500'],
        ]);
        $task->update(['state' => 'done', 'word' => null, 'answer' => $answer, 'heard_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function failed(Request $request, StudioTask $task): JsonResponse
    {
        $this->mustBeWorking($task);
        $task->update(['state' => 'failed', 'heard_at' => now()] + $request->validate(['word' => ['required', 'string', 'max:300']]));

        return response()->json(['ok' => true]);
    }

    private function one(StudioTask $t): array
    {
        return $t->only(['id', 'kind', 'ask', 'state', 'word', 'answer', 'created_at']) + ['asker' => $t->asker?->name];
    }

    private function mine(Request $request, StudioTask $task): void
    {
        abort_unless($request->user()->role === UserRole::Admin || $task->asked_by === $request->user()->id, 403, 'Somebody else asked for this.');
    }

    private function mustBeWorking(StudioTask $task): void
    {
        abort_if($task->state !== 'working', 409, 'Nobody waits for this any more.');
    }
}
