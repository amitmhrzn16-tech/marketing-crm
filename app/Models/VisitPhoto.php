<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitPhoto extends Model
{
    protected $fillable = [
        'client_visit_id', 'user_id', 'original_name', 'path', 'mime', 'size_bytes',
    ];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(ClientVisit::class, 'client_visit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
