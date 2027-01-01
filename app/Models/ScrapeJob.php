<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScrapeJob extends Model
{
    public const STATUS_QUEUED  = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE    = 'done';
    public const STATUS_FAILED  = 'failed';

    protected $fillable = [
        'job_id', 'source', 'keyword', 'location', 'requested_by',
        'status', 'started_at', 'finished_at',
        'created_leads', 'duplicate_leads', 'skipped_leads', 'error',
        'lead_search_id', 'run_id', 'count', 'max_usd', 'spent_usd', 'wants', 'kind', 'about',
    ];

    protected $casts = [
        'started_at'     => 'datetime',
        'finished_at'    => 'datetime',
        'created_leads'  => 'int',
        'duplicate_leads'=> 'int',
        'skipped_leads'  => 'int',
        'max_usd'        => 'float',
        'wants'          => 'array',
        'about'          => 'array',
        'spent_usd'      => 'float',
    ];

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
