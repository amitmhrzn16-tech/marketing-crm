<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Middleware\KnowVideoMaker;
use App\Models\ContentSchedule;
use App\Models\Link;
use App\Models\StudioTask;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoNote;
use App\Models\VideoPost;
use App\Services\MetaPosts;
use App\Support\Pieces;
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
            'maker' => ['set' => (string) $link->setting('key_hash') !== '', 'seen_at' => $link->checked_at?->toIso8601String(), 'can' => $link->setting('can')],
            'places' => MetaPosts::places() ?: null,
            'videos' => Video::query()->with(['asker:id,name', 'checker:id,name', 'notes.writer:id,name', 'tasks', 'posts'])
                ->when(! $this->isAdmin($user), fn ($q) => $q->where('asked_by', $user->id))
                ->latest('id')->limit(100)->get()->map(fn (Video $v) => $this->one($v)),
        ]);
    }

    /** How many finished videos wait for a check, for the other pages. */
    public function toCheck(Request $request): JsonResponse
    {
        return response()->json(['to_check' => Video::query()->where('state', 'ready')
            ->when(! $this->isAdmin($request->user()), fn ($q) => $q->where('asked_by', $request->user()->id))->count()]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($request->input('kind') === Video::REDESIGN) {
            return $this->storeOwn($request);
        }
        $asked = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(Video::KINDS)],
            'look' => ['required', Rule::in(Video::LOOKS)],
            'voice' => ['required', Rule::in(Video::VOICES)],
            'language' => ['required', Rule::in(Video::LANGUAGES)],
            'seconds' => ['required', 'integer', Rule::in([Video::AS_NEEDED, ...Video::SECONDS])],
            'idea' => ['required', 'string', 'max:5000'],
        ] + Video::settingRules('film'));
        $video = Video::create($asked + ['asked_by' => $request->user()->id, 'state' => 'waiting']);

        return response()->json($this->one($video->refresh()), 201);
    }

    /** Somebody's own video: it comes in pieces, and then waits for the studio computer. */
    private function storeOwn(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'language' => ['required', Rule::in(['ne', 'en'])],
            'seconds' => ['required', 'integer', 'between:1,'.Video::MOST_SECONDS],
            'idea' => ['nullable', 'string', 'max:2000'],
            'file' => ['required', 'array:name,size'],
            'file.name' => ['required', 'string', 'max:200', 'regex:/\.('.implode('|', StudioTask::FILES).')$/i'],
            'file.size' => ['required', 'integer', 'min:1', 'max:'.StudioTask::MOST_BYTES],
        ] + Video::settingRules(Video::REDESIGN), ['file.name.regex' => 'Choose an MP4, MOV, WebM or MKV video.', 'file.size.max' => 'The video is larger than 300 MB. Choose a smaller one.', 'seconds.between' => 'Choose a video of up to 3 minutes.']);
        Pieces::mustFit($asked['file']['size']);
        $video = Video::create(['idea' => $asked['idea'] ?? ''] + $asked + ['kind' => Video::REDESIGN, 'look' => Video::OWN, 'voice' => Video::OWN, 'asked_by' => $request->user()->id, 'state' => 'uploading']);

        return response()->json($this->one($video->refresh()), 201);
    }

    /** POST /videos/{video}/upload?at=N, the bytes as the body. */
    public function upload(Request $request, Video $video): JsonResponse
    {
        abort_unless($video->asked_by === $request->user()->id, 403, 'This is somebody else\'s video.');
        abort_if($video->state !== 'uploading', 409, 'This video is here already.');
        $have = Pieces::add($request, $video->sourcePath(), $video->file['size']);
        if (! is_int($have)) {
            return $have;
        }
        if ($have === $video->file['size']) {
            if (! Pieces::isVideo($video->sourcePath())) {
                $video->dropFiles();
                $video->delete();
                abort(422, 'This file is not a video.');
            }
            $video->update(['state' => 'waiting']);
        }

        return response()->json(['have' => $have]);
    }

    /** Which thumbnail goes with the video. */
    public function chooseCover(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        $id = $request->validate(['id' => ['required', 'string']])['id'];
        abort_unless(in_array($id, array_column($video->covers ?? [], 'id'), true), 404, 'This thumbnail is not here any more.');
        $video->update(['cover' => $id]);

        return response()->json($this->one($video));
    }

    public function coverFile(Video $video, string $cover): BinaryFileResponse
    {
        abort_unless(in_array($cover, array_column($video->covers ?? [], 'id'), true) && Storage::disk(Video::DISK)->exists($video->coverPath($cover)), 404);

        return response()->file(Storage::disk(Video::DISK)->path($video->coverPath($cover)), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=7200', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Request $request, Video $video): JsonResponse
    {
        $this->adminOnly($request);
        abort_if($video->state !== 'ready', 409, 'Only a finished video can be approved.');
        $video->update(['state' => 'approved', 'checked_by' => $request->user()->id, 'checked_at' => now()]);

        return response()->json($this->one($video));
    }

    /** A note at one moment of the video, while it is being checked. */
    public function note(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        $this->mustBeChecked($video);
        $said = $request->validate([
            'at_seconds' => ['required', 'integer', 'between:0,3600'],
            'about' => ['required', Rule::in(VideoNote::ABOUT)],
            'body' => ['required', 'string', 'max:500'],
        ]);
        abort_if($video->notes()->where('round', $video->tries)->count() >= 40, 422, 'That is enough notes for one version. Send it back first.');
        $video->notes()->create($said + ['user_id' => $request->user()->id, 'round' => $video->tries]);

        return response()->json($this->one($video->refresh()), 201);
    }

    public function dropNote(Request $request, Video $video, VideoNote $note): JsonResponse
    {
        $this->mine($request, $video);
        $this->mustBeChecked($video);
        abort_unless($note->video_id === $video->id && $note->round === $video->tries, 404);
        abort_unless($this->isAdmin($request->user()) || $note->user_id === $request->user()->id, 403, 'This is somebody else\'s note.');
        $note->delete();

        return response()->json($this->one($video->refresh()));
    }

    public function score(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        $this->mustBeChecked($video);
        $given = $request->validate(['part' => ['required', Rule::in(Video::SCORES)], 'points' => ['required', 'integer', 'between:1,5']]);
        $video->update(['score' => [...($video->score ?? []), $given['part'] => (int) $given['points']]]);

        return response()->json($this->one($video));
    }

    /** Back to the studio computer, with the notes of this version and what else to change. The old file stays until the new one is here. */
    public function change(Request $request, Video $video): JsonResponse
    {
        $this->mine($request, $video);
        $said = $request->validate(['wish' => ['nullable', 'string', 'max:2000'], 'seconds' => ['nullable', 'integer', Rule::in([Video::AS_NEEDED, ...Video::SECONDS])]] + Video::settingRules($video->kind));
        $seconds = $video->kind === Video::REDESIGN ? $video->seconds : (int) ($said['seconds'] ?? $video->seconds);
        $wish = $said['wish'] ?? '';
        $settings = isset($said['settings']) ? [...($video->settings ?? []), ...$said['settings']] : $video->settings;
        abort_if($video->state === 'approved' && ! $this->isAdmin($request->user()), 403, 'An approved video is changed by an admin.');
        abort_unless(in_array($video->state, ['ready', 'approved', 'failed'], true), 409, 'It is not finished yet.');
        $wish = trim($video->notes()->where('round', $video->tries)->get()->map->line()->implode("\n")."\n".$wish);
        abort_if($wish === '' && $settings == $video->settings && $seconds === $video->seconds, 422, 'Choose another setting or length, write what should be different, or add a note to the video.');
        $this->endPosts($video);
        $video->update(['state' => 'waiting', 'percent' => 0, 'word' => null, 'wish' => $wish ?: null, 'settings' => $settings, 'seconds' => $seconds, 'checked_by' => null, 'checked_at' => null]);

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
        $this->endPosts($video);
        $video->dropFiles();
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
        $v->loadMissing(['asker:id,name', 'checker:id,name', 'notes.writer:id,name', 'tasks', 'posts']);
        $last = fn (string $kind) => $v->tasks->firstWhere('kind', $kind);
        $signed = fn (string $name, array $with = []) => URL::temporarySignedRoute($name, now()->addHours(2), ['video' => $v->id] + $with, absolute: false);

        return $v->only(['id', 'title', 'kind', 'look', 'voice', 'language', 'seconds', 'idea', 'state', 'percent', 'word', 'wish', 'score', 'review', 'tries', 'settings', 'file', 'cover', 'size_bytes', 'made_at', 'checked_at', 'created_at']) + [
            'notes' => $v->notes->map(fn (VideoNote $n) => $n->only(['id', 'user_id', 'round', 'at_seconds', 'about', 'body']) + ['writer' => $n->writer?->name])->all(),
            'asker' => $v->asker?->name, 'checker' => $v->checker?->name,
            'watch' => $v->path ? $signed('videos.watch') : null,
            'covers' => array_map(fn (array $c) => $c + ['src' => $signed('videos.cover', ['cover' => $c['id']])], $v->covers ?? []),
            'posts' => $v->posts->take(10)->map(fn (VideoPost $p) => $p->only(['id', 'version', 'place', 'account', 'state', 'due_at', 'posted_at', 'link', 'word']))->values()->all(),
            'cover_task' => $last('cover')?->only(['id', 'state', 'word']),
            'caption_task' => $last('caption')?->only(['id', 'state', 'word']),
            'captions' => $v->tasks->where('kind', 'caption')->where('state', 'done')->take(3)->flatMap(fn (StudioTask $t) => array_map(fn (array $p) => ['title' => $p['title'], 'text' => $p['text']], $t->answer['parts'] ?? []))->values()->all(),
        ];
    }

    /** A video that is changed or removed is not posted any more. One that is on its way holds it here until it is through. */
    private function endPosts(Video $video): void
    {
        $video->posts()->where('state', 'waiting')->update(['state' => 'stopped', 'word' => 'Stopped, because the video was changed.']);
        abort_if($video->posts()->whereIn('state', VideoPost::GOING)->exists(), 409, 'It is being posted right now. Wait a few minutes.');
        $video->unsetRelation('posts');
    }

    private function isAdmin(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($this->isAdmin($request->user()), 403, 'Only an admin can do this.');
    }

    private function mustBeChecked(Video $video): void
    {
        abort_if($video->state !== 'ready', 409, 'Only a finished video that waits for a check is reviewed.');
    }

    private function mine(Request $request, Video $video): void
    {
        abort_unless($this->isAdmin($request->user()) || $video->asked_by === $request->user()->id, 403, 'This is somebody else\'s video.');
    }
}
