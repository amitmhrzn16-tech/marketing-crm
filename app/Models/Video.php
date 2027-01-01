<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One video somebody asked for.
 * waiting -> making -> ready -> approved. "Change it" and "Try again" put it back to waiting.
 */
class Video extends Model
{
    public const KINDS = ['story', 'song', 'talking', 'packrs', 'trend'];

    public const LOOKS = ['blox', 'real', 'pictures'];

    public const VOICES = ['letter', 'people', 'none'];

    public const LANGUAGES = ['ne', 'en', 'hi'];

    public const SECONDS = [15, 30, 60, 90];

    /** A studio computer that says nothing for this long has lost the job. */
    public const QUIET_MINUTES = 90;

    public const DISK = 'local';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    protected $casts = ['heard_at' => 'datetime', 'made_at' => 'datetime', 'checked_at' => 'datetime'];

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /** Where the pieces of an unfinished file are kept. */
    public function partPath(): string
    {
        return "videos/parts/{$this->id}.part";
    }
}
