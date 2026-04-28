<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentSchedule extends Model
{
    protected $fillable = [
        'creator_id', 'media_id',
        'scheduled_date', 'scheduled_time',
        'platform', 'title', 'caption', 'hashtags',
        'post_url', 'video_url', 'extra_links', 'notes',
        'status',
        'approval_status', 'approved_by', 'approved_at', 'rejection_reason',
        'verified_by', 'verified_at',
        'actual_reach', 'likes', 'comments', 'shares',
        'metrics_last_synced_at',
    ];

    protected $casts = [
        'scheduled_date'         => 'date',
        'hashtags'               => 'array',
        'extra_links'            => 'array',
        'status'                 => ContentStatus::class,
        'metrics_last_synced_at' => 'datetime',
        'approved_at'            => 'datetime',
        'verified_at'            => 'datetime',
    ];

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function media()
    {
        return $this->belongsTo(MediaVault::class, 'media_id');
    }

    /**
     * Reviewer feedback thread. Named `reviewComments` to avoid colliding with
     * the integer `comments` column (Instagram comment-count metric).
     */
    public function reviewComments(): HasMany
    {
        return $this->hasMany(ContentComment::class, 'content_schedule_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ContentAttachment::class, 'content_schedule_id');
    }

    /**
     * Performance % = (actual_reach / target_reach) * 100
     * against the matching DailyTarget row for the same date+platform+creator.
     */
    public function performancePercent(): float
    {
        $target = DailyTarget::query()
            ->where('creator_id', $this->creator_id)
            ->where('target_date', $this->scheduled_date)
            ->where('platform', $this->platform)
            ->value('target_reach');

        if (!$target || (int) $target === 0) {
            return 0;
        }

        return ((int) $this->actual_reach / (int) $target) * 100;
    }
}
