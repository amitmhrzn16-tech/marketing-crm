<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentAttachment extends Model
{
    protected $fillable = [
        'content_schedule_id',
        'file_name', 'mime_type', 'path', 'size_bytes',
        'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
    ];

    protected $appends = ['url'];

    public function getUrlAttribute(): string
    {
        return '/storage/' . ltrim((string) $this->path, '/');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContentSchedule::class, 'content_schedule_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
