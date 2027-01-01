<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** A video that somebody uploads in pieces, each with its place. A piece that came already is not added twice. */
class Pieces
{
    /** How much is here now, or an answer that says where to go on. */
    public static function add(Request $request, string $path, int $size): int|JsonResponse
    {
        $at = (int) $request->validate(['at' => ['required', 'integer', 'min:0']])['at'];
        $bytes = $request->getContent();
        abort_if($bytes === '' || strlen($bytes) > 2 * 1024 * 1024, 422, 'A piece is between 1 byte and 2 MB.');
        $disk = Storage::disk(Video::DISK);
        $have = $disk->exists($path) ? $disk->size($path) : 0;
        if ($at !== $have) {
            return response()->json(['message' => 'Send the piece that starts at "have".', 'have' => $have], 409);
        }
        abort_if($have + strlen($bytes) > $size, 422, 'This is more than the video holds.');
        $disk->makeDirectory(dirname($path));
        abort_if(file_put_contents($disk->path($path), $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes), 500, 'The piece could not be kept.');
        clearstatcache();

        return $have + strlen($bytes);
    }

    public static function isVideo(string $path): bool
    {
        return str_starts_with((string) Storage::disk(Video::DISK)->mimeType($path), 'video/');
    }

    public static function mustFit(int $size): void
    {
        abort_if(disk_free_space(Storage::disk(Video::DISK)->path('')) < $size + 1024 ** 3, 507, 'The site has no room for this video right now.');
    }
}
