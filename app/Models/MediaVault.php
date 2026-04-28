<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class MediaVault extends Model
{
    protected $table = 'media_vault';

    protected $fillable = [
        'uploaded_by', 'file_name', 'disk', 'path', 'mime_type', 'kind',
        'size_bytes', 'tags', 'title', 'description',
        'thumbnail_path', 'duration_seconds',
    ];

    protected $casts = [
        'tags'       => 'array',
        'size_bytes' => 'integer',
    ];

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path ? Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes(15)) : null;
    }
}
