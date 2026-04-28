<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TriggerAction;
use App\Enums\TriggerEvent;
use App\Jobs\ExecuteAutomationJob;
use App\Models\AutomationTrigger;
use App\Models\Client;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

final class AutomationEngine
{
    /**
     * Find every active trigger matching this event+payload and queue it.
     * $subject can be a Lead or a Client (or null for system events).
     */
    public function fire(TriggerEvent $event, array $payload, ?Model $subject = null): void
    {
        AutomationTrigger::query()
            ->where('event', $event->value)
            ->where('is_active', true)
            ->get()
            ->filter(fn (AutomationTrigger $t) => $t->matches($payload))
            ->each(function (AutomationTrigger $trigger) use ($subject, $payload) {
                $type = $this->subjectType($subject);
                $job  = ExecuteAutomationJob::dispatch(
                    $trigger->id,
                    $type,
                    $subject?->getKey(),
                    $payload,
                );
                if ($trigger->delay_minutes > 0) {
                    $job->delay(now()->addMinutes($trigger->delay_minutes));
                }
            });
    }

    public function execute(AutomationTrigger $trigger, ?Model $subject, array $payload): void
    {
        $log = $trigger->logs()->create([
            'lead_id'      => $subject instanceof Lead ? $subject->id : null,
            'subject_type' => $this->subjectType($subject),
            'subject_id'   => $subject?->getKey(),
            'status'       => 'queued',
            'executed_at'  => now(),
        ]);

        try {
            $response = match ($trigger->action) {
                TriggerAction::SendWhatsApp => $this->sendWhatsApp($trigger, $subject),
                TriggerAction::SendEmail    => $this->sendEmail($trigger, $subject),
                TriggerAction::SendSms      => $this->sendSms($trigger, $subject),
                TriggerAction::AssignOwner  => $this->assignOwner($trigger, $subject),
                TriggerAction::AddTag       => $this->addTag($trigger, $subject),
                TriggerAction::Webhook      => $this->webhook($trigger, $subject, $payload),
            };

            $log->update([
                'status'           => 'sent',
                'response_payload' => $response,
            ]);

            $trigger->increment('fired_count');
            $trigger->forceFill(['last_fired_at' => now()])->save();
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
    }

    private function subjectType(?Model $subject): ?string
    {
        return match (true) {
            $subject instanceof Client => 'client',
            $subject instanceof Lead   => 'lead',
            default                    => null,
        };
    }

    /** Phone number for either a Lead (phone) or Client (mobile). */
    private function phoneOf(?Model $s): ?string
    {
        if ($s instanceof Client) return $s->mobile;
        if ($s instanceof Lead)   return $s->phone;
        return null;
    }

    private function sendWhatsApp(AutomationTrigger $t, ?Model $s): array
    {
        $phone = $this->phoneOf($s);
        abort_if(!$phone, 422, 'Subject has no phone number.');
        $payload = $t->action_payload;
        return app(WhatsAppService::class)->sendTemplate(
            to: $phone,
            templateName: (string) ($payload['template'] ?? 'default'),
            bodyParams: array_map('strval', $payload['params'] ?? []),
            locale: $payload['locale'] ?? null,
        );
    }

    private function sendEmail(AutomationTrigger $t, ?Model $s): array
    {
        abort_if(!$s?->email, 422, 'Subject has no email.');
        $payload      = $t->action_payload;
        $personalizer = app(MessagePersonalizer::class);
        $extra        = $payload['params'] ?? [];

        return app(BrevoService::class)->sendTransactionalEmail(
            toEmail: $s->email,
            subject: $personalizer->render((string) ($payload['subject'] ?? ''), $s, $extra),
            htmlBody: $personalizer->render((string) ($payload['html']    ?? ''), $s, $extra),
            toName:  $s->name,
            params:  $extra,
        );
    }

    private function sendSms(AutomationTrigger $t, ?Model $s): array
    {
        $phone = $this->phoneOf($s);
        abort_if(!$phone, 422, 'Subject has no phone number.');
        return app(BrevoService::class)->sendSms(
            to: $phone,
            message: app(MessagePersonalizer::class)->render(
                (string) ($t->action_payload['message'] ?? ''),
                $s,
                $t->action_payload['params'] ?? [],
            ),
        );
    }

    private function assignOwner(AutomationTrigger $t, ?Model $s): array
    {
        $userId = (int) ($t->action_payload['user_id'] ?? 0);
        abort_if(!$s || !$userId, 422, 'Missing subject or user_id.');
        if ($s instanceof Client) {
            $s->update(['assigned_user_id' => $userId]);
        } else {
            $s->update(['assigned_to' => $userId]);
        }
        return ['assigned_to' => $userId];
    }

    private function addTag(AutomationTrigger $t, ?Model $s): array
    {
        $tag = (string) ($t->action_payload['tag'] ?? '');
        abort_if(!$s || $tag === '', 422, 'Missing subject or tag.');
        if ($s instanceof Client) {
            $s->update(['remarks' => trim(($s->remarks ?? '') . "\n#{$tag}")]);
        } else {
            $s->update(['notes' => trim(($s->notes ?? '') . "\n#{$tag}")]);
        }
        return ['tag' => $tag];
    }

    private function webhook(AutomationTrigger $t, ?Model $s, array $payload): array
    {
        $url = (string) ($t->action_payload['url'] ?? '');
        abort_if($url === '', 422, 'Webhook URL missing.');
        $body = [
            'event'        => $t->event?->value,
            'subject_type' => $this->subjectType($s),
            'subject_id'   => $s?->getKey(),
            'subject'      => $s?->only(['id', 'name', 'email']),
            'payload'      => $payload,
        ];
        return \Illuminate\Support\Facades\Http::timeout(10)->post($url, $body)->json() ?? [];
    }
}
