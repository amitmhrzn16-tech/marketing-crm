<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Middleware\KnowVideoMaker;
use App\Models\Link;
use App\Models\StudioTask;
use App\Models\Video;
use App\Support\Pieces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Ideas, scripts, captions and the study of a video. People ask here; the studio computer answers. */
class StudioTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $link = Link::named(KnowVideoMaker::NAME);

        return response()->json([
            'maker' => ['set' => (string) $link->setting('key_hash') !== '', 'seen_at' => $link->checked_at?->toIso8601String(), 'can' => $link->setting('can')],
            'tasks' => StudioTask::query()->with('asker:id,name')->whereNull('video_id')
                ->when($request->user()->role !== UserRole::Admin, fn ($q) => $q->where('asked_by', $request->user()->id))
                ->latest('id')->limit(40)->get()->map(fn (StudioTask $t) => $this->one($t)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(StudioTask::KINDS)]])['kind'];
        $ask = $request->validate(StudioTask::rules($kind), ['file.name.regex' => 'Choose an MP4, MOV, WebM or MKV video.', 'file.size.max' => 'The video is larger than 300 MB. Choose a smaller one.']);
        $upload = isset($ask['file']);
        if ($upload) {
            Pieces::mustFit($ask['file']['size']);
        }
        if (isset($ask['video'])) {
            $video = Video::query()->findOrFail($ask['video']);
            abort_unless($request->user()->role === UserRole::Admin || $video->asked_by === $request->user()->id, 403, 'This is somebody else\'s video.');
            abort_unless($video->path, 409, 'The video has to be finished first.');
            abort_if($video->tasks()->where('kind', $kind)->whereIn('state', ['waiting', 'working'])->exists(), 409, 'The studio computer is working on this already.');
        }
        $waiting = StudioTask::query()->where('asked_by', $request->user()->id)->whereIn('state', ['uploading', 'waiting', 'working'])->count();
        abort_if($waiting >= 10, 422, 'Ten of yours are waiting already. Wait until one is done.');
        $task = StudioTask::create(['asked_by' => $request->user()->id, 'kind' => $kind, 'ask' => $ask, 'video_id' => $ask['video'] ?? null, 'state' => $upload ? 'uploading' : 'waiting']);

        return response()->json($this->one($task->refresh()), 201);
    }

    /** POST /studio-tasks/{task}/piece?at=N, the bytes as the body. With the last piece the file is checked and waits for the studio. */
    public function piece(Request $request, StudioTask $task): JsonResponse
    {
        abort_unless($task->asked_by === $request->user()->id, 403, 'Somebody else asked for this.');
        abort_if($task->state !== 'uploading', 409, 'This video is here already.');
        $have = Pieces::add($request, $task->filePath(), $task->ask['file']['size']);
        if (! is_int($have)) {
            return $have;
        }
        if ($have === $task->ask['file']['size']) {
            if (! Pieces::isVideo($task->filePath())) {
                $task->delete();
                abort(422, 'This file is not a video.');
            }
            $task->update(['state' => 'waiting']);
        }

        return response()->json(['have' => $have]);
    }

    public function again(Request $request, StudioTask $task): JsonResponse
    {
        $this->mine($request, $task);
        abort_unless($task->state === 'failed', 409, 'Only one that failed is tried again.');
        abort_if(isset($task->ask['file']) && ! Storage::disk(Video::DISK)->exists($task->filePath()), 409, 'The video is not here any more. Upload it again.');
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
        $old = now()->subDays(StudioTask::KEEP_DAYS);
        StudioTask::query()->where('state', 'uploading')->where('updated_at', '<', $old)->get()->each->delete();
        StudioTask::query()->where('state', 'failed')->where('kind', 'study')->whereBetween('updated_at', [$old->copy()->subDays(5), $old])->get()->each->dropFile();
        $task = StudioTask::query()->where('state', 'working')->oldest('id')->first();
        while (! $task && $first = StudioTask::query()->where('state', 'waiting')->oldest('id')->first()) {
            // Two calls at once can't both take it: only one of them changes the row.
            $took = StudioTask::query()->whereKey($first->id)->where('state', 'waiting')->update(['state' => 'working', 'heard_at' => now()]);
            $task = $took === 1 ? $first : null;
        }

        return response()->json(['task' => $task?->only(['id', 'kind', 'ask'])]);
    }

    /** POST /video-maker/tasks/{task}/file: the uploaded video, for the studio computer only. */
    public function file(StudioTask $task): BinaryFileResponse
    {
        $this->mustBeWorking($task);
        $disk = Storage::disk(Video::DISK);
        abort_unless(isset($task->ask['file']) && $disk->exists($task->filePath()), 404, 'The video is not here any more.');

        return response()->file($disk->path($task->filePath()), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }

    /** POST /video-maker/tasks/{task}/picture?words=…&why=…: one finished thumbnail, the JPEG as the body. */
    public function picture(Request $request, StudioTask $task): JsonResponse
    {
        $this->mustBeWorking($task);
        abort_unless($task->kind === 'cover' && $task->video, 409, 'This task has no thumbnails.');
        $said = $request->validate(['words' => ['nullable', 'string', 'max:60'], 'why' => ['nullable', 'string', 'max:240']]);
        $bytes = $request->getContent();
        $size = strlen($bytes) > 0 && strlen($bytes) <= 2 * 1024 * 1024 ? @getimagesizefromstring($bytes) : false;
        abort_unless($size && $size[2] === IMAGETYPE_JPEG, 422, 'A thumbnail is a JPEG of up to 2 MB.');
        $video = $task->video;
        $id = Str::lower(Str::random(12));
        Storage::disk(Video::DISK)->put($video->coverPath($id), $bytes);
        $all = [['id' => $id, 'words' => $said['words'] ?? '', 'why' => $said['why'] ?? '', 'up' => $size[1] > $size[0]], ...($video->covers ?? [])];
        // The newest nine stay, and the chosen one always does.
        $keep = array_values(array_filter($all, fn (array $c, int $i) => $i < 9 || $c['id'] === $video->cover, ARRAY_FILTER_USE_BOTH));
        foreach (array_diff(array_column($all, 'id'), array_column($keep, 'id')) as $gone) {
            Storage::disk(Video::DISK)->delete($video->coverPath($gone));
        }
        $video->forceFill(['covers' => $keep])->save();

        return response()->json(['id' => $id], 201);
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
        $task->dropFile();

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
