<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AgentCase;
use App\Models\Client;
use App\Models\ContentSchedule;
use App\Models\Lead;
use App\Models\SlackConfig;
use App\Support\ShopWords;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Slack notifier — sends Block Kit messages to one of three configured channels:
 *  - 'content'   — content-creation pipeline events
 *  - 'marketing' — lead / client / sales pipeline events
 *  - 'shops'     — the best shops found, for the team to write to
 *
 * Whether an event actually fires is controlled by the per-channel
 * `enabled` flag and `events` allowlist stored in `slack_configs`.
 */
final class SlackNotifier
{
    /** Channel → list of events that channel handles. */
    public const EVENTS = [
        'content' => [
            'content.created',
            'content.updated',
            'content.comment_added',
            'content.approved',
            'content.rejected',
            'content.verified',
            'content.published',
        ],
        'marketing' => [
            'lead.created',
            'lead.webhook_received',
            'client.created',
            'chat.finished',
        ],
        'shops' => [
            'shops.best',
        ],
    ];

    public const EVENT_LABELS = [
        'content.created'        => 'New content submitted',
        'content.updated'        => 'Content edited',
        'content.comment_added'  => 'Review comment added',
        'content.approved'       => 'Content approved',
        'content.rejected'       => 'Changes requested',
        'content.verified'       => 'Content verified',
        'content.published'      => 'Content marked published',
        'lead.created'           => 'New lead added',
        'lead.webhook_received'  => 'Lead from ad webhook',
        'client.created'         => 'New client added',
        'chat.finished'          => 'Talk on the website chat',
        'shops.best'             => 'The best shops to write to',
    ];

    /**
     * Generic dispatcher — formats and sends if the event is allowlisted on
     * its channel. Silent on failure (logs warning) so business logic is never
     * blocked by a Slack outage.
     */
    public function dispatchEvent(string $event, string $title, string $body = '', array $fields = [], array $context = []): void
    {
        // Slack failures must never break business logic — wrap the entire
        // dispatch (formatting + HTTP) in a single try/catch.
        try {
            $channel = $this->channelForEvent($event);
            if ($channel === null) return;

            $cfg = SlackConfig::find($channel);
            if (!$cfg || !$cfg->enabled || !$cfg->webhook_url) return;
            if (!in_array($event, $cfg->events ?? [], true)) return;

            $payload = $this->buildPayload($event, $title, $body, $fields, $context);
            Http::timeout(3)->post($cfg->webhook_url, $payload);
        } catch (\Throwable $e) {
            Log::warning('slack.notify_failed', [
                'event'   => $event,
                'channel' => $channel ?? null,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public function notifyContent(string $event, ContentSchedule $schedule, ?string $extra = null): void
    {
        $schedule->loadMissing(['creator:id,name']);
        $tags = is_array($schedule->hashtags) ? $schedule->hashtags : [];

        $fields = [
            ['label' => 'Creator',    'value' => $schedule->creator?->name ?? '—'],
            ['label' => 'Platform',   'value' => ucfirst((string) $schedule->platform)],
            ['label' => 'Scheduled',  'value' => $this->formatSchedule($schedule)],
            ['label' => 'Status',     'value' => str_replace('_', ' ', (string) ($schedule->status?->value ?? $schedule->status))],
            ['label' => 'Approval',   'value' => ucfirst((string) $schedule->approval_status)],
            ['label' => 'Video link', 'value' => $schedule->video_url ?: '_(none yet)_'],
        ];

        $body = '';
        if ($schedule->caption) {
            $body .= "*Caption:*\n" . $this->truncate($schedule->caption, 1500) . "\n\n";
        }
        if (count($tags) > 0) {
            $body .= "*Hashtags:* " . implode(' ', array_map(fn ($t) => "#{$t}", $tags)) . "\n\n";
        }
        if ($schedule->notes) {
            $body .= "*Internal notes:* " . $this->truncate($schedule->notes, 500) . "\n\n";
        }
        if ($schedule->rejection_reason) {
            $body .= "*Rejection reason:* " . $schedule->rejection_reason . "\n\n";
        }
        if ($extra) {
            $body .= $extra;
        }

        $this->dispatchEvent($event, $schedule->title ?: 'Untitled post', trim($body), $fields, [
            "Post #{$schedule->id}",
        ]);
    }

    public function notifyContentComment(ContentSchedule $schedule, string $author, string $body): void
    {
        $schedule->loadMissing(['creator:id,name']);

        $this->dispatchEvent(
            'content.comment_added',
            $schedule->title ?: 'Untitled post',
            "*{$author} commented:*\n" . $this->truncate($body, 2000),
            [
                ['label' => 'Creator',  'value' => $schedule->creator?->name ?? '—'],
                ['label' => 'Platform', 'value' => ucfirst((string) $schedule->platform)],
                ['label' => 'Approval', 'value' => ucfirst((string) $schedule->approval_status)],
            ],
            ["Post #{$schedule->id}"]
        );
    }

    public function notifyLead(string $event, Lead $lead, ?string $extra = null): void
    {
        $fields = [
            ['label' => 'Name',   'value' => $lead->name],
            ['label' => 'Email',  'value' => $lead->email],
            ['label' => 'Phone',  'value' => $lead->phone],
            ['label' => 'Source', 'value' => $lead->source],
            ['label' => 'Status', 'value' => is_object($lead->status) ? $lead->status->value : $lead->status],
        ];

        $body = '';
        if ($lead->scrape_keyword) {
            $body .= "*Keyword/campaign:* {$lead->scrape_keyword}\n";
        }
        if ($lead->source_handle) {
            $body .= "*Handle/ID:* {$lead->source_handle}\n";
        }
        if ($extra) {
            $body .= $extra;
        }

        $this->dispatchEvent($event, $lead->name ?: 'Unknown lead', trim($body), $fields, ["Lead #{$lead->id}"]);
    }

    /**
     * A finished talk on the website: who, what it wanted, what to watch out for, and the talk itself.
     * What a visitor typed is shown as it is and tags nobody.
     */
    public function notifyChat(array $report, AgentCase $case): void
    {
        $safe = fn (string $x) => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $x);
        $lines = array_filter([
            "*{$report['heat']}*",
            ...array_map(fn ($f) => ":rotating_light: *Serious:* {$safe($f)}", $report['serious']),
            ...array_map(fn ($f) => ":warning: {$safe($f)}", $report['flags']),
            ...array_map(fn ($f) => ":star: {$safe($f)}", $report['good']),
            '', $safe($report['summary']), "*Next:* {$report['next']}", '', '*The talk*', '```'.str_replace('```', "'''", $safe($this->truncate($report['talk'], 2000))).'```',
        ], fn ($x) => $x !== null);
        $this->dispatchEvent('chat.finished', $safe($report['title']), implode("\n", $lines), array_map(fn ($f) => ['label' => $f[0], 'value' => $safe($f[1])], $report['facts']),
            array_filter(["Chat #{$case->id}", $case->page ? 'Started on '.$safe($case->page) : null]));
    }

    public function notifyClient(string $event, Client $client): void
    {
        $fields = [
            ['label' => 'Name',     'value' => $client->name],
            ['label' => 'Email',    'value' => $client->email ?? null],
            ['label' => 'Phone',    'value' => $client->phone ?? null],
            ['label' => 'Status',   'value' => is_object($client->status ?? null) ? $client->status->value : ($client->status ?? null)],
            ['label' => 'Priority', 'value' => $client->priority ?? null],
        ];

        $this->dispatchEvent($event, $client->name ?: 'Unnamed client', '', $fields, ["Client #{$client->id}"]);
    }

    /**
     * The best shops in one message, each with its reason and a link into marketing.
     * No phone number goes along. False when it is off, has no address, or Slack didn't take it.
     *
     * @param iterable<\App\Models\ShopScore> $scores
     */
    public function bestShops(iterable $scores): bool
    {
        $cfg = SlackConfig::find('shops');
        if (! $cfg?->enabled || ! $cfg->address() || ! in_array('shops.best', $cfg->events ?? [], true)) {
            return false;
        }
        $lines = [];
        foreach ($scores as $s) {
            $why = ShopWords::why($s->facts);
            $lines[] = sprintf("*<%s|%s>*  %d out of 100\n%s", url("/admin/leads/{$s->lead_id}"), self::plain($s->lead->name), $s->score, self::plain($why));
        }
        if ($lines === []) {
            return false;
        }
        $title = count($lines) === 1 ? '1 good shop to write to' : count($lines).' good shops to write to';
        try {
            return Http::timeout(5)->post($cfg->address(), $this->buildPayload('shops.best', $title, implode("\n\n", $lines), [], ['The message for each is ready in marketing, under Leads, Shop scores. A person sends it.']))->successful();
        } catch (\Throwable $e) {
            Log::warning('slack.notify_failed', ['event' => 'shops.best', 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** A shop's name comes from the web: in Slack <!channel> would call everybody. */
    private static function plain(string $s): string
    {
        return str_replace(['&', '<', '>', '|', '*'], ['&amp;', '&lt;', '&gt;', ' ', ''], trim(preg_replace('/\s+/u', ' ', $s) ?? ''));
    }

    /** Send a one-off test message — used by the admin settings UI. */
    public function sendTest(string $channel): array
    {
        $cfg = SlackConfig::find($channel);
        if (!$cfg) {
            return ['ok' => false, 'message' => "Unknown channel: {$channel}"];
        }
        if (!$cfg->address()) {
            return ['ok' => false, 'message' => $channel === 'shops' ? 'No Slack address is saved yet. Add one under Marketing & Sales, or here.' : 'No Slack address is saved for this channel yet.'];
        }

        $payload = $this->buildPayload(
            'test',
            "Test message · {$channel} channel",
            "If you can read this, the webhook is wired up correctly. Sent from PACKRS COURIER admin settings.",
            [['label' => 'Channel', 'value' => $channel]],
            ['Test message · ' . now()->toDateTimeString() . ' UTC']
        );

        try {
            $r = Http::timeout(5)->post($cfg->address(), $payload);
            return [
                'ok'      => $r->successful(),
                'status'  => $r->status(),
                'message' => $r->successful() ? 'Test message sent.' : ('Slack rejected: ' . $r->body()),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function channelForEvent(string $event): ?string
    {
        foreach (self::EVENTS as $channel => $events) {
            if (in_array($event, $events, true)) return $channel;
        }
        return null;
    }

    private function buildPayload(string $event, string $title, string $body, array $fields, array $context): array
    {
        $emoji = match (true) {
            str_ends_with($event, '.created')          => '🆕',
            str_ends_with($event, '.updated')          => '✏️',
            str_ends_with($event, '.comment_added')    => '💬',
            str_ends_with($event, '.approved')         => '✅',
            str_ends_with($event, '.rejected')         => '⚠️',
            str_ends_with($event, '.verified')         => '✔️',
            str_ends_with($event, '.published')        => '🚀',
            str_ends_with($event, '.webhook_received') => '📥',
            $event === 'chat.finished'                 => '💬',
            default                                    => '🔔',
        };
        $label = self::EVENT_LABELS[$event] ?? ucwords(str_replace(['.', '_'], [' · ', ' '], $event));

        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => "{$emoji} {$label}"]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*" . $this->truncate($title, 200) . "*"]],
        ];

        if ($body !== '') {
            $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $this->truncate($body, 2900)]];
        }

        $fieldEls = [];
        foreach ($fields as $f) {
            $val = $this->stringify($f['value'] ?? null);
            if ($val === '') continue;
            $fieldEls[] = ['type' => 'mrkdwn', 'text' => "*{$f['label']}:*\n" . $this->truncate($val, 1900)];
        }
        foreach (array_chunk($fieldEls, 10) as $chunk) {
            $blocks[] = ['type' => 'section', 'fields' => $chunk];
        }

        if (!empty($context)) {
            $blocks[] = [
                'type' => 'context',
                'elements' => array_map(
                    fn ($t) => ['type' => 'mrkdwn', 'text' => $this->truncate((string) $t, 200)],
                    $context
                ),
            ];
        }

        return [
            'text'   => "{$label}: " . $this->truncate($title, 150),
            'blocks' => $blocks,
        ];
    }

    private function formatSchedule(ContentSchedule $s): string
    {
        $date = $s->scheduled_date?->toDateString() ?? '—';
        $time = $s->scheduled_time ? substr((string) $s->scheduled_time, 0, 5) : null;
        return $time ? "{$date} {$time}" : $date;
    }

    private function truncate(string $s, int $max): string
    {
        return strlen($s) > $max ? substr($s, 0, $max - 3) . '...' : $s;
    }

    /**
     * Robustly turn an arbitrary value into the string we'll show in Slack.
     * Handles backed/unit enums, dates, arrays, bools — Slack's API only
     * accepts strings.
     */
    private function stringify(mixed $v): string
    {
        if ($v === null)                     return '';
        if (is_string($v))                   return $v;
        if ($v instanceof \BackedEnum)       return (string) $v->value;
        if ($v instanceof \UnitEnum)         return $v->name;
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d H:i');
        if (is_bool($v))                     return $v ? 'yes' : 'no';
        if (is_array($v))                    return json_encode($v, JSON_UNESCAPED_SLASHES) ?: '';
        if (is_numeric($v))                  return (string) $v;
        if (is_object($v) && method_exists($v, '__toString')) return (string) $v;
        return '';
    }
}
