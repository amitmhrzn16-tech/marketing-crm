<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AutomationTrigger;
use App\Models\Client;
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
        public ?string $subjectType,
        public ?int $subjectId,
        public array $payload,
    ) {
    }

    public function handle(AutomationEngine $engine): void
    {
        $trigger = AutomationTrigger::find($this->triggerId);
        if (!$trigger || !$trigger->is_active) {
            return;
        }

        $subject = match ($this->subjectType) {
            'lead'   => $this->subjectId ? Lead::find($this->subjectId)   : null,
            'client' => $this->subjectId ? Client::find($this->subjectId) : null,
            default  => null,
        };

        $engine->execute($trigger, $subject, $this->payload);
    }
}
