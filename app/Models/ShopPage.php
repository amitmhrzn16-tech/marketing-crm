<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One public Instagram or TikTok page of a lead: its numbers, and how often its comments speak of delivery. */
class ShopPage extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['last_posts' => 'array', 'says' => 'array', 'problems' => 'array', 'asks' => 'array', 'react' => 'float',
        'last_post_at' => 'datetime', 'read_at' => 'datetime', 'comments_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function url(): string
    {
        return $this->source === 'tiktok' ? "https://www.tiktok.com/@{$this->handle}" : "https://www.instagram.com/{$this->handle}/";
    }
}
