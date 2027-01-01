<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\KnowVideoMaker;
use App\Models\Link;
use App\Models\StudioTask;
use App\Models\Video;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * What the studio computer calls. It always calls us, so nothing at home is open to the internet.
 * It takes one video at a time, says how far it is, and sends the file in small pieces.
 */
class VideoMakerController extends Controller
{
    private const MOST_BYTES = 500 * 1024 * 1024;

    private const PIECE_BYTES = 2 * 1024 * 1024;

    /**
     * POST /video-maker/next: the one it has already, or else the oldest that waits.
     * can: what it makes by itself; the rest stays here for somebody to make by hand. busy: it only says that it is on.
     */
    public function next(Request $request): JsonResponse
    {
        $request->validate([
            'busy' => ['boolean'], 'can' => ['array:kind,look,voice,language'],
            'can.kind' => ['required_with:can', 'array'], 'can.kind.*' => [Rule::in([...Video::KINDS, Video::REDESIGN])],
            'can.look' => ['required_with:can', 'array'], 'can.look.*' => [Rule::in([...Video::LOOKS, Video::OWN])],
            'can.voice' => ['required_with:can', 'array'], 'can.voice.*' => [Rule::in([...Video::VOICES, Video::OWN])],
            'can.language' => ['required_with:can', 'array'], 'can.language.*' => [Rule::in(Video::LANGUAGES)],
        ]);
        $can = $request->input('can');
        $link = Link::named(KnowVideoMaker::NAME);
        if ($can !== null && $link->setting('can') != $can) {
            $link->update(['settings' => ['can' => $can] + $link->settings]);
        }
        $fits = fn (Builder $q) => collect($can ?? [])->each(fn (array $all, string $what) => $q->whereIn($what, $all));
        Video::query()->where('state', 'making')->where('heard_at', '<', now()->subMinutes(Video::QUIET_MINUTES))
            ->update(['state' => 'waiting', 'percent' => 0, 'word' => 'The studio computer went quiet, so it waits again.']);

        Video::query()->where('state', 'uploading')->where('updated_at', '<', now()->subDays(StudioTask::KEEP_DAYS))->get()->each(function (Video $v) {
            $v->dropFiles();
            $v->delete();
        });

        if ($request->boolean('busy')) {
            return response()->json(['video' => null]);
        }
        if ($mine = Video::query()->where('state', 'making')->tap($fits)->oldest('id')->first()) {
            return $this->job($mine);
        }
        while ($video = Video::query()->where('state', 'waiting')->tap($fits)->oldest('updated_at')->oldest('id')->first()) {
            // Two calls at once can't both take it: only one of them changes the row.
            $took = Video::query()->whereKey($video->id)->where('state', 'waiting')
                ->update(['state' => 'making', 'percent' => 0, 'word' => null, 'heard_at' => now(), 'tries' => $video->tries + 1, 'updated_at' => now()]);
            if ($took === 1) {
                Storage::disk(Video::DISK)->delete($video->partPath());

                return $this->job($video->refresh());
            }
        }

        return response()->json(['video' => null]);
    }

    /** POST /video-maker/{video}/source: the person's own video, for the studio computer only. */
    public function source(Video $video): BinaryFileResponse
    {
        $this->mustBeMaking($video);
        $disk = Storage::disk(Video::DISK);
        abort_unless($disk->exists($video->sourcePath()), 404, 'The video is not on the site any more. Upload it again.');

        return response()->file($disk->path($video->sourcePath()), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }

    public function progress(Request $request, Video $video): JsonResponse
    {
        $this->mustBeMaking($video);
        $said = $request->validate(['percent' => ['required', 'integer', 'between:0,99'], 'word' => ['nullable', 'string', 'max:300'], 'seconds' => ['sometimes', 'integer', 'between:8,200']]);
        $video->update($said + ['heard_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** POST /video-maker/{video}/piece?at=N, the bytes as the body. A piece that came already is not added twice. */
    public function piece(Request $request, Video $video): JsonResponse
    {
        $this->mustBeMaking($video);
        $at = $request->validate(['at' => ['required', 'integer', 'min:0']])['at'];
        $bytes = $request->getContent();
        abort_if($bytes === '' || strlen($bytes) > self::PIECE_BYTES, 422, 'A piece is between 1 byte and 2 MB.');
        $disk = Storage::disk(Video::DISK);
        $have = $disk->exists($video->partPath()) ? $disk->size($video->partPath()) : 0;
        if ((int) $at !== $have) {
            return response()->json(['message' => 'Send the piece that starts at "have".', 'have' => $have], 409);
        }
        abort_if($have + strlen($bytes) > self::MOST_BYTES, 422, 'The video is larger than 500 MB.');
        $disk->makeDirectory('videos/parts');
        abort_if(file_put_contents($disk->path($video->partPath()), $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes), 500, 'The piece could not be kept.');
        clearstatcache();
        $video->update(['heard_at' => now()]);

        return response()->json(['have' => $have + strlen($bytes)]);
    }

    /** POST /video-maker/{video}/done: the whole file is here, unchanged, and is a video. */
    public function done(Request $request, Video $video): JsonResponse
    {
        $this->mustBeMaking($video);
        $sum = $request->validate([
            'sha256' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'word' => ['nullable', 'string', 'max:300'],
            'review' => ['nullable', 'array:score,parts,good,left,fixed,rounds,at'],
            'review.score' => ['required_with:review', 'numeric', 'between:0,10'],
            'review.parts' => ['required_with:review', 'array:'.implode(',', Video::REVIEWED)], 'review.parts.*' => ['numeric', 'between:0,10'],
            'review.good' => ['array', 'max:6'], 'review.good.*' => ['string', 'max:300'],
            'review.left' => ['array', 'max:6'], 'review.left.*' => ['string', 'max:300'],
            'review.fixed' => ['array', 'max:6'], 'review.fixed.*' => ['string', 'max:300'],
            'review.rounds' => ['integer', 'between:1,9'], 'review.at' => ['date'],
        ]);
        $disk = Storage::disk(Video::DISK);
        $part = $video->partPath();
        abort_unless($disk->exists($part), 422, 'No file was sent.');
        if (! hash_equals(hash_file('sha256', $disk->path($part)), $sum['sha256']) || $disk->mimeType($part) !== 'video/mp4') {
            $disk->delete($part);
            abort(422, 'The file came damaged, or is not an MP4 video. Send it again from the start.');
        }
        $old = $video->path;
        $path = "videos/{$video->id}-".Str::random(20).'.mp4';
        $disk->move($part, $path);
        $video->update(['state' => 'ready', 'percent' => 100, 'word' => $sum['word'] ?? null, 'path' => $path, 'size_bytes' => $disk->size($path), 'made_at' => now(), 'heard_at' => now(), 'score' => null, 'review' => $sum['review'] ?? null, 'checked_by' => null, 'checked_at' => null]);
        if ($old) {
            $disk->delete($old);
        }
        $disk->delete($video->sourcePath()); // the studio computer keeps its own copy
        $this->alsoMake($video);

        return response()->json(['ok' => true]);
    }

    public function failed(Request $request, Video $video): JsonResponse
    {
        $this->mustBeMaking($video);
        $video->update(['state' => 'failed', 'heard_at' => now()] + $request->validate(['word' => ['required', 'string', 'max:300']]));
        Storage::disk(Video::DISK)->delete($video->partPath());

        return response()->json(['ok' => true]);
    }

    /** Three thumbnails and three captions come with the first version, when somebody wants them. */
    private function alsoMake(Video $video): void
    {
        if (! ($video->settings['extras'] ?? false)) {
            return;
        }
        $colour = $video->settings['colour'] ?? 'yellow';
        foreach (['cover' => ['design' => 'mix', 'colour' => $colour], 'caption' => ['way' => 'mix', 'platform' => 'instagram', 'language' => $video->language]] as $kind => $ask) {
            if (! $video->tasks()->where('kind', $kind)->exists()) {
                StudioTask::create(['asked_by' => $video->asked_by, 'video_id' => $video->id, 'kind' => $kind, 'ask' => ['video' => $video->id] + $ask, 'state' => 'waiting']);
            }
        }
    }

    private function mustBeMaking(Video $video): void
    {
        abort_if($video->state !== 'making', 409, 'This video is not being made any more.');
    }

    private function job(Video $video): JsonResponse
    {
        return response()->json(['video' => $video->only(['id', 'title', 'kind', 'look', 'voice', 'language', 'seconds', 'idea', 'wish', 'tries', 'settings', 'file'])]);
    }
}
