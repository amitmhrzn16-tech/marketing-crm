<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TriggerAction;
use App\Enums\TriggerEvent;
use Illuminate\Database\Eloquent\Model;

class AutomationTrigger extends Model
{
    protected $fillable = [
        'created_by', 'name', 'is_active',
        'event', 'condition', 'action', 'action_payload',
        'delay_minutes', 'fired_count', 'last_fired_at',
    ];

    protected $casts = [
        'event'          => TriggerEvent::class,
        'action'         => TriggerAction::class,
        'condition'      => 'array',
        'action_payload' => 'array',
        'is_active'      => 'boolean',
        'delay_minutes'  => 'integer',
        'last_fired_at'  => 'datetime',
    ];

    /**
     * Condition DSL — minimal matcher over arbitrary key/value pairs.
     * Keys supported: from_status, to_status, source, platform, etc.
     */
    public function matches(array $payload): bool
    {
        foreach ($this->condition ?? [] as $key => $expected) {
            if (!array_key_exists($key, $payload)) {
                return false;
            }
            $actual = $payload[$key];
            if (is_array($expected)) {
                if (!in_array($actual, $expected, true)) {
                    return false;
                }
            } elseif ((string) $actual !== (string) $expected) {
                return false;
            }
        }
        return true;
    }

    public function logs()
    {
        return $this->hasMany(AutomationTriggerLog::class, 'trigger_id');
    }
}
