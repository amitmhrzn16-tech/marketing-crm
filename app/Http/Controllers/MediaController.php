<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MediaVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file'        => 'required|file|max:512000', // 500 MB
            'title'       => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'tags'        => 'array',
            'tags.*'      => 'string',
        ]);

        $file = $request->file('file');
        $mime = $file->getMimeType() ?? 'application/octet-stream';
        $kind = match (true) {
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'image/') => 'photo',
            str_starts_with($mime, 'audio/') => 'audio',
            $mime === 'application/pdf'      => 'pdf',
            default                          => 'other',
        };

        $disk = (string) config('filesystems.default', 'local');
        $path = $file->store('media/' . date('Y/m'), $disk);

        $media = MediaVault::create([
            'uploaded_by' => $request->user()->id,
            'file_name'   => $file->getClientOriginalName(),
            'disk'        => $disk,
            'path'        => $path,
            'mime_type'   => $mime,
            'kind'        => $kind,
            'size_bytes'  => (int) $file->getSize(),
            'tags'        => $data['tags']        ?? [],
            'title'       => $data['title']       ?? null,
            'description' => $data['description'] ?? null,
        ]);

        return response()->json($media, 201);
    }

    public function destroy(Request $request, MediaVault $media): JsonResponse
    {
        abort_if($media->uploaded_by !== $request->user()->id, 403);
        Storage::disk($media->disk)->delete($media->path);
        $media->delete();
        return response()->json(['ok' => true]);
    }
}
