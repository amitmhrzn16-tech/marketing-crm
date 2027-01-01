<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Middleware\KnowVideoMaker;
use App\Models\ContentSchedule;
use App\Models\Link;
use App\Models\User;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Videos: ask for one, watch it, and let an admin approve it. A creator sees their own, an admin sees all. */
class VideoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $link = Link::named(KnowVideoMaker::NAME);

        return response()->json([
            'maker' => ['set' => (string) $link->setting('key_hash') !== '', 'seen_at' => $link->checked_at?->toIso8601String()],
            'videos' => Video::query()->with(['asker:id,name', 'checker:id,name'])
                ->when(! $this->isAdmin($user), fn ($q) => $q->where('asked_by', $user->id))
                ->latest('id')->limit(100)->get()->map(fn (Video $v) => $this->one($v)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(Video::KINDS)],
            'look' => ['required', Rule::in(Video::LOOKS)],
            'voice' => ['required', Rule::in(Video::VOICES)],
            'language' => ['required', Rule::in(Video::LANGUAGES)],
            'seconds' => ['required', 'integer', Rule::in(Video::SECONDS)],
            'idea' => ['required', 'string', 'max:5000'],
        ]);
        $video = Video::create($asked + ['asked_by' => $request->user()->id, 'state' => 'waiting']);

        return response()->json($this->one($video->refresh()), 201);
    }

    public function approve(Request $request, Video $video): JsonResponse
    {
        $this->adminOnly($request);
        abort_if($video->state !== 'ready', 409, 'Only a finished video can be approved.');
        $video->update(['state' => 'approved', 'checked_by' => $request->user()->id, 'checked_at' => now()]);

        return response()->json($this->one($video));
    }

    /** Back to the studio computer, with what to change. The old file stays until the new one is here. */
    public function change(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        $wish = $request->validate(['wish' => ['required', 'string', 'max:2000']])['wish'];
        abort_if($video->state === 'approved' && ! $this->isAdmin($request->user()), 403, 'An approved video is changed by an admin.');
        abort_unless(in_array($video->state, ['ready', 'approved', 'failed'], true), 409, 'It is not finished yet.');
        $video->update(['state' => 'waiting', 'percent' => 0, 'word' => null, 'wish' => $wish, 'checked_by' => null, 'checked_at' => null]);

        return response()->json($this->one($video));
    }

    public function again(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        abort_if($video->state !== 'failed', 409, 'Only a video that failed is tried again.');
        $video->update(['state' => 'waiting', 'percent' => 0, 'word' => null]);

        return response()->json($this->one($video));
    }

    /** Puts an approved video on the content calendar. It publishes nothing. */
    public function calendar(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        abort_if($video->state !== 'approved', 409, 'An admin approves the video first.');
        $plan = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['distinct', Rule::in(['tiktok', 'instagram', 'facebook', 'youtube'])],
            'caption' => ['nullable', 'string', 'max:2200'],
        ]);
        DB::transaction(function () use ($plan, $video, $request) {
            foreach ($plan['platforms'] as $platform) {
                ContentSchedule::create(['creator_id' => $video->asked_by ?? $request->user()->id, 'scheduled_date' => $plan['scheduled_date'], 'platform' => $platform,
                    'title' => $video->title, 'caption' => $plan['caption'] ?? null, 'status' => 'planned', 'approval_status' => 'pending', 'notes' => "Video {$video->id} on the Videos page."]);
            }
        });

        return response()->json(['planned' => count($plan['platforms'])], 201);
    }

    public function destroy(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        abort_if($video->state === 'making', 409, 'It is being made right now.');
        abort_if($video->state === 'approved' && ! $this->isAdmin($request->user()), 403, 'An approved video is removed by an admin.');
        Storage::disk(Video::DISK)->delete(array_filter([$video->path, $video->partPath()]));
        $video->delete();

        return response()->json(['ok' => true]);
    }

    /** The file itself. A <video> can't send a sign-in, so the address is signed and ends after two hours. */
    public function watch(Video $video): BinaryFileResponse
    {
        abort_unless($video->path && Storage::disk(Video::DISK)->exists($video->path), 404);

        return response()->file(Storage::disk(Video::DISK)->path($video->path), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, max-age=7200', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** A new key for the studio computer, seen this once. The old one stops. */
    public function makeKey(Request $request): JsonResponse
    {
        $key = 'packrs_video_'.Str::random(48);
        Link::named(KnowVideoMaker::NAME)->fill(['settings' => ['key_hash' => hash('sha256', $key)], 'secrets' => [], 'on' => true, 'checked_at' => null, 'changed_by' => $request->user()->id])->save();

        return response()->json(['key' => $key, 'address' => url('/api/video-maker')], 201);
    }

    public function dropKey(): JsonResponse
    {
        Link::query()->where('name', KnowVideoMaker::NAME)->delete();

        return response()->json(['ok' => true]);
    }

    private function one(Video $v): array
    {
        $v->loadMissing(['asker:id,name', 'checker:id,name']);

        return $v->only(['id', 'title', 'kind', 'look', 'voice', 'language', 'seconds', 'idea', 'state', 'percent', 'word', 'wish', 'size_bytes', 'made_at', 'checked_at', 'created_at']) + [
            'asker' => $v->asker?->name, 'checker' => $v->checker?->name,
            'watch' => $v->path ? URL::temporarySignedRoute('videos.watch', now()->addHours(2), ['video' => $v->id], absolute: false) : null,
        ];
    }

    private function isAdmin(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($this->isAdmin($request->user()), 403, 'Only an admin can do this.');
    }

    private function mine(Request $request, Video $video): void
    {
        abort_unless($this->isAdmin($request->user()) || $video->asked_by === $request->user()->id, 403, 'This is somebody else\'s video.');
    }
}
