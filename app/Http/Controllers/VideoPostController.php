<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Link;
use App\Models\Video;
use App\Models\VideoPost;
use App\Services\MetaPosts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Posting an approved video on Facebook and Instagram. Only an admin does it. */
class VideoPostController extends Controller
{
    /** POST /videos/{video}/posts: now, or at a time. */
    public function store(Request $request, Video $video): JsonResponse
    {
        $this->adminOnly($request);
        $open = MetaPosts::places();
        abort_if(! $open, 409, 'Connect Facebook and Instagram first, under Setup, Connections.');
        $given = $request->validate([
            'places' => ['required', 'array', 'min:1'],
            'places.*' => ['distinct', Rule::in(array_keys($open))],
            'caption' => ['nullable', 'string', 'max:2200'],
            'at' => ['nullable', 'date', 'after:now', 'before:+60 days'],
            'again' => ['boolean'],
        ], ['places.*.in' => 'This place is not connected.', 'at.after' => 'This time has passed. Choose a later one.', 'at.before' => 'Choose a time in the next 60 days.']);
        $due = isset($given['at']) ? Carbon::parse($given['at'])->utc()->setTimezone(config('app.timezone')) : now();
        $page = (string) Link::named(MetaPosts::NAME)->setting('page_id');
        DB::transaction(function () use ($request, $video, $given, $open, $due, $page) {
            $v = Video::query()->lockForUpdate()->findOrFail($video->id);
            abort_if($v->state !== 'approved', 409, 'An admin approves the video first.');
            foreach ($given['places'] as $place) {
                $had = $v->posts()->where('place', $place)->where('version', $v->tries)->pluck('state');
                abort_if($had->intersect(VideoPost::OPEN)->isNotEmpty(), 409, ucfirst($place).' has this video waiting already. Stop that one first.');
                abort_if($had->contains('posted') && ! ($given['again'] ?? false), 409, 'This video is on '.ucfirst($place).' already.');
                $v->posts()->create(['version' => $v->tries, 'place' => $place, 'page_id' => $page, 'account' => $open[$place], 'caption' => $given['caption'] ?? null, 'state' => 'waiting', 'due_at' => $due, 'next_at' => $due, 'asked_by' => $request->user()->id]);
            }
        });

        return response()->json(['ok' => true], 201);
    }

    /** DELETE /videos/{video}/posts/{post}: stops one that waits for its time. */
    public function stop(Request $request, Video $video, VideoPost $post): JsonResponse
    {
        $this->adminOnly($request);
        abort_unless($post->video_id === $video->id, 404);
        $stopped = VideoPost::query()->whereKey($post->id)->where('state', 'waiting')->update(['state' => 'stopped', 'word' => null]);
        abort_if($stopped !== 1, 409, 'It is on its way already, so it can\'t be stopped here.');

        return response()->json(['ok' => true]);
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->role === UserRole::Admin, 403, 'Only an admin can do this.');
    }
}
