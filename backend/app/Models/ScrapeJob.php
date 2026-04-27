<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScrapeJob extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id', 'source', 'keyword', 'status',
        'started_at', 'finished_at',
        'records_fetched', 'created_leads', 'duplicate_leads', 'skipped_leads',
        'error', 'requested_by',
    ];

    protected $casts = [
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
    ];
}
