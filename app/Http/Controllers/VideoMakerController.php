<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What the studio computer calls. It always calls us, so nothing at home is open to the internet.
 * It takes one video at a time, says how far it is, and sends the file in small pieces.
 */
class VideoMakerController extends Controller
{
    private const MOST_BYTES = 500 * 1024 * 1024;

    private const PIECE_BYTES = 2 * 1024 * 1024;

    /** POST /video-maker/next: the one it has already, or else the oldest that waits. */
    public function next(): JsonResponse
    {
        Video::query()->where('state', 'making')->where('heard_at', '<', now()->subMinutes(Video::QUIET_MINUTES))
            ->update(['state' => 'waiting', 'percent' => 0, 'word' => 'The studio computer went quiet, so it waits again.']);

        if ($mine = Video::query()->where('state', 'making')->oldest('id')->first()) {
            return $this->job($mine);
        }
        while ($video = Video::query()->where('state', 'waiting')->oldest('updated_at')->oldest('id')->first()) {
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

    public function progress(Request $request, Video $video): JsonResponse
    {
        $this->mustBeMaking($video);
        $said = $request->validate(['percent' => ['required', 'integer', 'between:0,99'], 'word' => ['nullable', 'string', 'max:300']]);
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
        $sum = $request->validate(['sha256' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'word' => ['nullable', 'string', 'max:300']]);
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
        $video->update(['state' => 'ready', 'percent' => 100, 'word' => $sum['word'] ?? null, 'path' => $path, 'size_bytes' => $disk->size($path), 'made_at' => now(), 'heard_at' => now(), 'checked_by' => null, 'checked_at' => null]);
        if ($old) {
            $disk->delete($old);
        }

        return response()->json(['ok' => true]);
    }

    public function failed(Request $request, Video $video): JsonResponse
    {
        $this->mustBeMaking($video);
        $video->update(['state' => 'failed', 'heard_at' => now()] + $request->validate(['word' => ['required', 'string', 'max:300']]));
        Storage::disk(Video::DISK)->delete($video->partPath());

        return response()->json(['ok' => true]);
    }

    private function mustBeMaking(Video $video): void
    {
        abort_if($video->state !== 'making', 409, 'This video is not being made any more.');
    }

    private function job(Video $video): JsonResponse
    {
        return response()->json(['video' => $video->only(['id', 'title', 'kind', 'look', 'voice', 'language', 'seconds', 'idea', 'wish', 'tries'])]);
    }
}
