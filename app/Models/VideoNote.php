<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody saw at one moment of a video. round: the version it is about. */
class VideoNote extends Model
{
    public const ABOUT = ['voice', 'pictures', 'words', 'sound', 'story', 'other'];

    protected $guarded = ['id'];

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** How the studio computer reads it: "0:12, voice: too fast". */
    public function line(): string
    {
        return sprintf('%d:%02d, %s: %s', intdiv($this->at_seconds, 60), $this->at_seconds % 60, $this->about, $this->body);
    }
}
