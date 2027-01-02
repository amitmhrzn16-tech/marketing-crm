<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** How good a lead one shop is, and whether the team was told and somebody wrote. */
class ShopScore extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['facts' => 'array', 'scored_at' => 'datetime', 'told_at' => 'datetime', 'written_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(ShopPage::class, 'lead_id', 'lead_id');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by');
    }
}
