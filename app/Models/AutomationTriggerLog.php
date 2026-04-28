<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationTriggerLog extends Model
{
    protected $fillable = [
        'trigger_id', 'lead_id', 'subject_type', 'subject_id',
        'status', 'error', 'response_payload', 'executed_at',
    ];

    protected $casts = [
        'response_payload' => 'array',
        'executed_at'      => 'datetime',
    ];

    public function trigger()
    {
        return $this->belongsTo(AutomationTrigger::class, 'trigger_id');
    }
}
