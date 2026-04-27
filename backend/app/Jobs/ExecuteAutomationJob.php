<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AutomationTrigger;
use App\Models\Lead;
use App\Services\AutomationEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExecuteAutomationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 60;

    public function __construct(
        public int $triggerId,
        public ?int $leadId,
        public array $payload,
    ) {
    }

    public function handle(AutomationEngine $engine): void
    {
        $trigger = AutomationTrigger::find($this->triggerId);
        if (!$trigger || !$trigger->is_active) {
            return;
        }
        $lead = $this->leadId ? Lead::find($this->leadId) : null;
        $engine->execute($trigger, $lead, $this->payload);
    }
}
