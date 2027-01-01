<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One video on one place, now or at a chosen time.
 * waiting -> sending -> checking -> publishing -> posted, or failed, or stopped by a person.
 * Nobody can see it before "publishing".
 */
class VideoPost extends Model
{
    public const PLACES = ['instagram', 'facebook'];

    public const OPEN = ['waiting', 'sending', 'checking', 'publishing'];

    /** It has left here, so it can't be stopped any more. */
    public const GOING = ['sending', 'checking', 'publishing'];

    protected $guarded = ['id'];

    protected $casts = ['version' => 'integer', 'misses' => 'integer', 'due_at' => 'datetime', 'next_at' => 'datetime', 'started_at' => 'datetime', 'posted_at' => 'datetime'];

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}
