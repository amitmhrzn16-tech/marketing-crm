<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SlackConfig;
use App\Services\SlackNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SlackController extends Controller
{
    public function index(): JsonResponse
    {
        // Auto-create rows so the UI always has both channels to display.
        foreach (array_keys(SlackNotifier::EVENTS) as $channel) {
            SlackConfig::firstOrCreate(['channel' => $channel], [
                'enabled'     => true,
                'webhook_url' => null,
                'events'      => SlackNotifier::EVENTS[$channel],
            ]);
        }

        $configs = SlackConfig::all()->keyBy('channel');

        $payload = [];
        foreach (SlackNotifier::EVENTS as $channel => $events) {
            $cfg = $configs->get($channel);
            $payload[] = [
                'channel'          => $channel,
                'enabled'          => (bool) ($cfg->enabled ?? false),
                'webhook_url'      => $cfg->webhook_url ?? null,
                // Where it posts: its own address, the marketing and sales one, or nowhere yet.
                'uses'             => $cfg?->webhook_url ? 'own' : ($cfg?->address() ? 'marketing' : null),
                'events'           => $cfg->events ?? [],
                'available_events' => array_map(
                    fn ($e) => ['key' => $e, 'label' => SlackNotifier::EVENT_LABELS[$e] ?? $e],
                    $events,
                ),
            ];
        }

        return response()->json($payload);
    }

    public function update(Request $request, string $channel): JsonResponse
    {
        $this->ensureKnownChannel($channel);

        // An address saved earlier stays as it is. A new one has to be Slack's own, not a channel's name or link.
        $saved = SlackConfig::find($channel)?->webhook_url;
        $data = $request->validate([
            'enabled'     => 'sometimes|boolean',
            'webhook_url' => ['sometimes', 'nullable', 'string', 'max:500', ...($saved !== null && $request->input('webhook_url') === $saved ? [] : ['url', 'starts_with:https://hooks.slack.com/'])],
            'events'      => 'sometimes|array',
            'events.*'    => 'string',
        ], array_fill_keys(['webhook_url.url', 'webhook_url.starts_with'], "This needs the address Slack gives, starting with https://hooks.slack.com/. A channel's name or link doesn't work here.".($channel === 'shops' ? ' Leave it empty to use the marketing and sales channel.' : '')));

        // Filter events to those actually supported by this channel.
        if (isset($data['events'])) {
            $allowed         = SlackNotifier::EVENTS[$channel];
            $data['events']  = array_values(array_intersect($data['events'], $allowed));
        }

        $cfg = SlackConfig::firstOrCreate(['channel' => $channel]);
        $cfg->fill($data)->save();

        return response()->json($cfg->fresh());
    }

    public function test(string $channel, SlackNotifier $slack): JsonResponse
    {
        $this->ensureKnownChannel($channel);
        $result = $slack->sendTest($channel);
        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    private function ensureKnownChannel(string $channel): void
    {
        if (!array_key_exists($channel, SlackNotifier::EVENTS)) {
            abort(404, "Unknown Slack channel: {$channel}");
        }
    }
}
