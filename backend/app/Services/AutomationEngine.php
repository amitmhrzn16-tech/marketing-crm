<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TriggerAction;
use App\Enums\TriggerEvent;
use App\Jobs\ExecuteAutomationJob;
use App\Models\AutomationTrigger;
use App\Models\Lead;

final class AutomationEngine
{
    /**
     * Find every active trigger matching this event+payload and queue it.
     * Payload keys should match the condition DSL (from_status, to_status, source…).
     */
    public function fire(TriggerEvent $event, array $payload, ?Lead $lead = null): void
    {
        AutomationTrigger::query()
            ->where('event', $event->value)
            ->where('is_active', true)
            ->get()
            ->filter(fn (AutomationTrigger $t) => $t->matches($payload))
            ->each(function (AutomationTrigger $trigger) use ($lead, $payload) {
                $job = ExecuteAutomationJob::dispatch($trigger->id, $lead?->id, $payload);
                if ($trigger->delay_minutes > 0) {
                    $job->delay(now()->addMinutes($trigger->delay_minutes));
                }
            });
    }

    /**
     * Executes a single trigger. Called from the queued job.
     */
    public function execute(AutomationTrigger $trigger, ?Lead $lead, array $payload): void
    {
        $log = $trigger->logs()->create([
            'lead_id'     => $lead?->id,
            'status'      => 'queued',
            'executed_at' => now(),
        ]);

        try {
            $response = match ($trigger->action) {
                TriggerAction::SendWhatsApp => $this->sendWhatsApp($trigger, $lead),
                TriggerAction::SendEmail    => $this->sendEmail($trigger, $lead),
                TriggerAction::SendSms      => $this->sendSms($trigger, $lead),
                TriggerAction::AssignOwner  => $this->assignOwner($trigger, $lead),
                TriggerAction::AddTag       => $this->addTag($trigger, $lead),
                TriggerAction::Webhook      => $this->webhook($trigger, $payload),
            };

            $log->update([
                'status'           => 'sent',
                'response_payload' => $response,
            ]);

            $trigger->increment('fired_count');
            $trigger->forceFill(['last_fired_at' => now()])->save();
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function sendWhatsApp(AutomationTrigger $t, ?Lead $lead): array
    {
        abort_if(!$lead?->phone, 422, 'Lead has no phone number.');
        $payload = $t->action_payload;
        return app(WhatsAppService::class)->sendTemplate(
            to: $lead->phone,
            templateName: (string) ($payload['template'] ?? 'default'),
            bodyParams: array_map('strval', $payload['params'] ?? []),
            locale: $payload['locale'] ?? null,
        );
    }

    private function sendEmail(AutomationTrigger $t, ?Lead $lead): array
    {
        abort_if(!$lead?->email, 422, 'Lead has no email.');
        $payload = $t->action_payload;
        return app(BrevoService::class)->sendTransactionalEmail(
            toEmail: $lead->email,
            subject: (string) ($payload['subject'] ?? ''),
            htmlBody: (string) ($payload['html']    ?? ''),
            toName:  $lead->name,
            params:  $payload['params'] ?? [],
        );
    }

    private function sendSms(AutomationTrigger $t, ?Lead $lead): array
    {
        abort_if(!$lead?->phone, 422, 'Lead has no phone number.');
        return app(BrevoService::class)->sendSms(
            to: $lead->phone,
            message: (string) ($t->action_payload['message'] ?? ''),
        );
    }

    private function assignOwner(AutomationTrigger $t, ?Lead $lead): array
    {
        $userId = (int) ($t->action_payload['user_id'] ?? 0);
        abort_if(!$lead || !$userId, 422, 'Missing lead or user_id.');
        $lead->update(['assigned_to' => $userId]);
        return ['assigned_to' => $userId];
    }

    private function addTag(AutomationTrigger $t, ?Lead $lead): array
    {
        // Tags live in notes for this minimal scaffold.
        $tag = (string) ($t->action_payload['tag'] ?? '');
        abort_if(!$lead || $tag === '', 422, 'Missing lead or tag.');
        $lead->update(['notes' => trim(($lead->notes ?? '') . "\n#{$tag}")]);
        return ['tag' => $tag];
    }

    private function webhook(AutomationTrigger $t, array $payload): array
    {
        $url = (string) ($t->action_payload['url'] ?? '');
        abort_if($url === '', 422, 'Webhook URL missing.');
        return \Illuminate\Support\Facades\Http::timeout(10)->post($url, $payload)->json() ?? [];
    }
}
