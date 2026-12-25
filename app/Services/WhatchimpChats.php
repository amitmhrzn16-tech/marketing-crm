<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Message;
use Illuminate\Support\Carbon;

/** Copies a client's WhatsApp conversation from WhatChimp into messages, each message once. Sends nothing. */
class WhatchimpChats
{
    public function __construct(private readonly WhatchimpService $whatchimp) {}

    /** @return array{0: int, 1: int} new messages, and how many WhatChimp showed */
    public function import(Client $client): array
    {
        $data = $this->whatchimp->fetchConversation($client->mobile);
        $list = $data['data'] ?? $data['messages'] ?? $data['conversation'] ?? (isset($data[0]) ? $data : null);
        // WhatChimp says no with a 200 and status "0".
        if ($list === null && isset($data['status']) && (string) $data['status'] !== '1') {
            throw new NoConversation((string) ($data['message'] ?? 'Whatchimp returned an error envelope'));
        }

        $list = array_filter((array) $list, 'is_array');
        $imported = 0;
        foreach ($list as $m) {
            $externalId = $m['id'] ?? $m['message_id'] ?? $m['uuid'] ?? null;
            $body = $m['message'] ?? $m['text'] ?? $m['body'] ?? null;
            $in = in_array($m['direction'] ?? $m['type'] ?? null, ['in', 'incoming', 'received'], true);

            $known = Message::query()->where('client_id', $client->id)->where('channel', 'whatsapp')
                ->when($externalId, fn ($q) => $q->where('meta->external_id', $externalId))
                ->when(! $externalId && $body, fn ($q) => $q->where('body', $body)->where('created_at', '>=', now()->subDays(14)))
                ->exists();
            if ($known) {
                continue;
            }
            Message::create([
                'client_id' => $client->id, 'user_id' => null, 'channel' => 'whatsapp', 'direction' => $in ? 'in' : 'out',
                'to_addr' => $in ? null : $client->mobile, 'from_addr' => $in ? $client->mobile : null,
                'body' => is_string($body) ? $body : null, 'status' => $in ? 'received' : 'sent',
                'sent_at' => $this->time($m['sent_at'] ?? $m['created_at'] ?? $m['timestamp'] ?? null),
                'meta' => ['external_id' => $externalId, 'provider' => 'whatchimp', 'raw' => $m],
            ]);
            $imported++;
        }

        return [$imported, count($list)];
    }

    /** WhatChimp doesn't document its times: a date in words, or seconds since 1970. */
    private function time(mixed $raw): Carbon
    {
        try {
            return match (true) {
                $raw === null || $raw === '' => now(),
                is_numeric($raw) => Carbon::createFromTimestamp((int) ($raw > 1e11 ? $raw / 1000 : $raw)),
                default => Carbon::parse((string) $raw),
            };
        } catch (\Throwable) {
            return now();
        }
    }
}
