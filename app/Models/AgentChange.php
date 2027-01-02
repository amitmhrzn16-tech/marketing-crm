<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentChange extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['sop' => 'array', 'version' => 'integer', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
