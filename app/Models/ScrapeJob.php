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
    ];

    protected $casts = [
        'started_at'     => 'datetime',
        'finished_at'    => 'datetime',
        'created_leads'  => 'int',
        'duplicate_leads'=> 'int',
        'skipped_leads'  => 'int',
    ];

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
