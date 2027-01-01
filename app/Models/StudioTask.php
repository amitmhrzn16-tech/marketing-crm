<?php

declare(strict_types=1);

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Something the studio computer writes or looks into. (uploading ->) waiting -> working -> done, or failed. */
class StudioTask extends Model
{
    public const KINDS = ['ideas', 'script', 'caption', 'study', 'cover'];

    /** How a caption begins. */
    public const WAYS = ['mix', 'offer', 'question', 'story', 'steps'];

    /** A studio computer that says nothing for this long has lost the task. */
    public const QUIET_MINUTES = 45;

    /** Links are fetched on somebody's own computer, so only these sites are allowed. */
    public const SITES = ['youtube.com', 'youtu.be', 'instagram.com', 'tiktok.com', 'facebook.com', 'fb.watch'];

    public const MOST_BYTES = 300 * 1024 * 1024;

    public const FILES = ['mp4', 'mov', 'm4v', 'webm', 'mkv'];

    /** An uploaded video that nobody finished or needs any more goes away by itself. */
    public const KEEP_DAYS = 2;

    protected $guarded = ['id'];

    protected $casts = ['ask' => 'array', 'answer' => 'array', 'heard_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(fn (self $task) => $task->dropFile());
    }

    /** Where an uploaded video waits until the studio computer has studied it. */
    public function filePath(): string
    {
        return "studio-uploads/{$this->id}.video";
    }

    public function dropFile(): void
    {
        Storage::disk(Video::DISK)->delete($this->filePath());
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    /** What has to be filled in for each kind. */
    public static function rules(string $kind): array
    {
        $language = ['required', Rule::in(Video::LANGUAGES)];

        return match ($kind) {
            'ideas' => ['about' => ['nullable', 'string', 'max:400'], 'sort' => ['required', Rule::in(['mix', 'song', 'story', 'lesson'])], 'where' => ['required', Rule::in(['np', 'in', 'all'])]],
            'script' => ['about' => ['required', 'string', 'max:3000'], 'sort' => ['required', Rule::in(Video::KINDS)], 'language' => $language, 'seconds' => ['required', 'integer', Rule::in(Video::SECONDS)]],
            'caption' => ['video' => ['nullable', 'integer'], 'way' => ['nullable', Rule::in(self::WAYS)], 'about' => ['required_without:video', 'nullable', 'string', 'max:2000'], 'platform' => ['required', Rule::in(['tiktok', 'instagram', 'facebook', 'youtube'])], 'language' => $language],
            'cover' => ['video' => ['required', 'integer'], 'design' => ['required', Rule::in(Video::DESIGNS)], 'colour' => ['required', Rule::in(Video::COLOURS)], 'words' => ['nullable', 'string', 'max:40']],
            'study' => ['file' => ['required_without:link', 'prohibits:link', 'array:name,size'],
                'file.name' => ['required_with:file', 'string', 'max:200', 'regex:/\.('.implode('|', self::FILES).')$/i'],
                'file.size' => ['required_with:file', 'integer', 'min:1', 'max:'.self::MOST_BYTES],
                'link' => ['required_without:file', 'string', 'max:500', function (string $name, mixed $link, Closure $fail) {
                if (! self::isKnownLink((string) $link)) {
                    $fail('Use a link from YouTube, Instagram, TikTok or Facebook. It starts with https.');
                }
            }]],
        };
    }

    public static function isKnownLink(string $link): bool
    {
        $u = parse_url($link);
        if (! filter_var($link, FILTER_VALIDATE_URL) || ($u['scheme'] ?? '') !== 'https' || isset($u['user']) || isset($u['port'])) {
            return false;
        }
        $host = strtolower($u['host'] ?? '');

        return collect(self::SITES)->contains(fn (string $site) => $host === $site || str_ends_with($host, '.'.$site));
    }
}
