<?php

declare(strict_types=1);

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/** Something the studio computer writes or looks into. waiting -> working -> done, or failed. */
class StudioTask extends Model
{
    public const KINDS = ['ideas', 'script', 'caption', 'study'];

    /** A studio computer that says nothing for this long has lost the task. */
    public const QUIET_MINUTES = 45;

    /** Links are fetched on somebody's own computer, so only these sites are allowed. */
    public const SITES = ['youtube.com', 'youtu.be', 'instagram.com', 'tiktok.com', 'facebook.com', 'fb.watch'];

    protected $guarded = ['id'];

    protected $casts = ['ask' => 'array', 'answer' => 'array', 'heard_at' => 'datetime'];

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
            'caption' => ['about' => ['required', 'string', 'max:2000'], 'platform' => ['required', Rule::in(['tiktok', 'instagram', 'facebook', 'youtube'])], 'language' => $language],
            'study' => ['link' => ['required', 'string', 'max:500', function (string $name, mixed $link, Closure $fail) {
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
