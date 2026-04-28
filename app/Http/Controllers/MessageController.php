<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\EmailTemplate;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\AakashSmsService;
use App\Services\BrevoService;
use App\Services\MessagePersonalizer;
use App\Services\WhatchimpService;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Message::query()
            ->with(['lead:id,name,email,phone', 'client:id,name,email,mobile', 'user:id,name'])
            ->orderByDesc('id');

        if ($c = $request->query('channel'))    $q->where('channel', $c);
        if ($d = $request->query('direction'))  $q->where('direction', $d);
        if ($s = $request->query('status'))     $q->where('status', $s);
        if ($lid = $request->query('lead_id'))  $q->where('lead_id', $lid);
        if ($cid = $request->query('client_id')) $q->where('client_id', $cid);

        if ($needle = $request->query('q')) {
            $q->where(fn ($w) => $w
                ->where('body', 'like', "%{$needle}%")
                ->orWhere('to_addr', 'like', "%{$needle}%"));
        }

        return response()->json($q->paginate(50));
    }

    public function thread(Request $request, Lead $lead): JsonResponse
    {
        $msgs = Message::query()
            ->where('lead_id', $lead->id)
            ->where('channel', 'whatsapp')
            ->orderBy('id')
            ->get();

        return response()->json([
            'lead'     => $lead->only(['id', 'name', 'email', 'phone', 'status']),
            'messages' => $msgs,
        ]);
    }

    public function sendWhatsApp(Request $request, Lead $lead, WhatsAppService $wa, WhatchimpService $wc): JsonResponse
    {
        if (!$request->user()->hasPermission('whatsapp_content')) {
            abort(403, 'You do not have permission to send WhatsApp messages.');
        }

        $data = $request->validate([
            'template' => 'nullable|string',
            'params'   => 'array',
            'params.*' => 'string',
            'locale'   => 'nullable|string',
            'body'     => 'nullable|string',
        ]);

        if (empty($data['template']) && empty($data['body'])) {
            return response()->json(['message' => 'Provide either template or body.'], 422);
        }

        abort_if(!$lead->phone, 422, 'Lead has no phone.');

        // Personalize the freeform body — numeric template params are already
        // ordered, no substitution needed there. WhatsApp ignores HTML, so we
        // strip it down to plain text after substitution.
        $personalizer = app(MessagePersonalizer::class);
        $renderedBody = empty($data['body'])
            ? null
            : $personalizer->toPlainText($personalizer->render($data['body'], $lead, $data['params'] ?? []));

        $msg = Message::create([
            'lead_id'   => $lead->id,
            'user_id'   => $request->user()->id,
            'channel'   => 'whatsapp',
            'direction' => 'out',
            'to_addr'   => $lead->phone,
            'template'  => $data['template'] ?? null,
            'body'      => $renderedBody,
            'status'    => 'queued',
        ]);

        $provider = $wc->isConfigured() ? 'whatchimp' : 'meta';
        try {
            if (!empty($data['template'])) {
                $resp = $provider === 'whatchimp'
                    ? $wc->sendTemplate($lead->phone, $data['template'], $data['params'] ?? [], $data['locale'] ?? null)
                    : $wa->sendTemplate($lead->phone, $data['template'], $data['params'] ?? [], $data['locale'] ?? null);
            } else {
                $resp = $provider === 'whatchimp'
                    ? $wc->sendText($lead->phone, (string) $renderedBody)
                    : $wa->sendText($lead->phone, (string) $renderedBody);
            }
            $msg->update(['status' => 'sent', 'sent_at' => now(), 'meta' => ['provider' => $provider, 'response' => $resp]]);
        } catch (\Throwable $e) {
            $msg->update(['status' => 'failed', 'error' => $e->getMessage()]);
            return response()->json(['message' => $e->getMessage(), 'record' => $msg], 502);
        }

        return response()->json($msg, 201);
    }

    public function sendBulk(Request $request, WhatsAppService $wa, BrevoService $br, AakashSmsService $sms, WhatchimpService $wc): JsonResponse
    {
        $data = $request->validate([
            'channel'      => ['required', Rule::in(['whatsapp', 'email', 'sms'])],
            'lead_ids'     => 'nullable|array',
            'lead_ids.*'   => 'integer|exists:leads,id',
            'client_ids'   => 'nullable|array',
            'client_ids.*' => 'integer|exists:clients,id',
            'template'     => 'nullable|string',
            'template_id'  => 'nullable|exists:email_templates,id',
            'subject'      => 'nullable|string|max:200',
            'body'         => 'nullable|string',
            'params'       => 'array',
            'params.*'     => 'string',
        ]);

        if (empty($data['lead_ids']) && empty($data['client_ids'])) {
            return response()->json(['message' => 'Provide lead_ids or client_ids.'], 422);
        }

        $perm = match ($data['channel']) {
            'whatsapp' => 'whatsapp_content',
            'email'    => 'email_content',
            'sms'      => 'sms_content',
        };
        if (!$request->user()->hasPermission($perm)) {
            abort(403, "You do not have permission to send {$data['channel']}.");
        }

        // Load full models so we can substitute {{name}} etc per recipient.
        $recipients = collect();
        if (!empty($data['lead_ids'])) {
            $recipients = $recipients->merge(
                Lead::whereIn('id', $data['lead_ids'])->get()
                    ->map(fn ($l) => ['kind' => 'lead', 'id' => $l->id, 'email' => $l->email, 'phone' => $l->phone, 'model' => $l])
            );
        }
        if (!empty($data['client_ids'])) {
            $recipients = $recipients->merge(
                Client::whereIn('id', $data['client_ids'])->get()
                    ->map(fn ($c) => ['kind' => 'client', 'id' => $c->id, 'email' => $c->email, 'phone' => $c->mobile, 'model' => $c])
            );
        }

        $personalizer = app(MessagePersonalizer::class);
        $queued = 0; $failed = 0; $records = [];

        foreach ($recipients as $r) {
            $to = $data['channel'] === 'email' ? $r['email'] : $r['phone'];
            if (!$to) { $failed++; continue; }

            $extra   = $data['params'] ?? [];
            $body    = $personalizer->render($data['body'] ?? null,    $r['model'], $extra);
            $subject = $personalizer->render($data['subject'] ?? null, $r['model'], $extra);

            // SMS and WhatsApp are plain-text channels — strip any HTML so
            // the recipient doesn't see literal `<p>` tags.
            if ($data['channel'] !== 'email') {
                $body = $personalizer->toPlainText($body);
            }

            $record = Message::create([
                'lead_id'     => $r['kind'] === 'lead'   ? $r['id'] : null,
                'client_id'   => $r['kind'] === 'client' ? $r['id'] : null,
                'user_id'     => $request->user()->id,
                'channel'     => $data['channel'],
                'direction'   => 'out',
                'to_addr'     => $to,
                'template'    => $data['template'] ?? null,
                'template_id' => $data['template_id'] ?? null,
                'body'        => $body !== '' ? $body : null,
                'status'      => 'queued',
            ]);

            try {
                $resp = match ($data['channel']) {
                    'whatsapp' => $wc->isConfigured()
                        ? (!empty($data['template'])
                            ? $wc->sendTemplate($to, $data['template'], $data['params'] ?? [], null)
                            : $wc->sendText($to, $body))
                        : (!empty($data['template'])
                            ? $wa->sendTemplate($to, $data['template'], $data['params'] ?? [], null)
                            : $wa->sendText($to, $body)),
                    'email'    => $br->sendTransactionalEmail($to, $subject !== '' ? $subject : '(no subject)', $body),
                    'sms'      => $sms->isConfigured()
                        ? $sms->send($to, $body)
                        : $br->sendSms($to, $body),
                };
                $providerName = match ($data['channel']) {
                    'whatsapp' => $wc->isConfigured() ? 'whatchimp' : 'meta',
                    'email'    => 'brevo',
                    'sms'      => $sms->isConfigured() ? 'aakashsms' : 'brevo',
                };

                // Whatchimp returns 200 OK with {status: "0", message: "..."} on rejection.
                $providerBody = $resp['body'] ?? $resp;
                $rejected = is_array($providerBody)
                    && array_key_exists('status', $providerBody)
                    && (string) $providerBody['status'] === '0';

                if ($rejected) {
                    $record->update([
                        'status' => 'failed',
                        'error'  => (string) ($providerBody['message'] ?? 'rejected by provider'),
                        'meta'   => ['provider' => $providerName, 'response' => $resp],
                    ]);
                    $failed++;
                } else {
                    $providerBodyArr = is_array($providerBody) ? $providerBody : [];
                    $externalId = $providerBodyArr['wa_message_id']
                        ?? $providerBodyArr['message_id']
                        ?? $providerBodyArr['id']
                        ?? ($providerBodyArr['data']['id'] ?? null);
                    $record->update([
                        'status'  => 'sent',
                        'sent_at' => now(),
                        'meta'    => array_filter([
                            'provider'    => $providerName,
                            'response'    => $resp,
                            'external_id' => $externalId,
                        ]),
                    ]);
                    $queued++;

                    // Auto-expense: charge the per-channel rate to the sending user.
                    $rate = (float) (config('services.message_rates.' . $data['channel']) ?? 0);
                    if ($rate > 0) {
                        Expense::create([
                            'user_id'      => $request->user()->id,
                            'client_id'    => $record->client_id,
                            'message_id'   => $record->id,
                            'category'     => $data['channel'],
                            'source'       => 'auto',
                            'quantity'     => 1,
                            'unit_amount'  => $rate,
                            'amount'       => $rate,
                            'description'  => ucfirst($data['channel']) . ' send via ' . $providerName,
                            'status'       => 'approved',      // auto-approved system charge
                            'approved_by'  => $request->user()->id,
                            'approved_at'  => now(),
                            'incurred_on'  => now()->toDateString(),
                        ]);
                    }
                }
                $records[] = $record;
            } catch (\Throwable $e) {
                $record->update(['status' => 'failed', 'error' => $e->getMessage()]);
                $failed++;
                $records[] = $record;
            }
        }

        return response()->json(['sent' => $queued, 'failed' => $failed, 'records' => $records]);
    }

    public function syncWhatchimp(Request $request, Client $client, WhatchimpService $wc): JsonResponse
    {
        if (!$wc->isConfigured()) {
            abort(422, 'Whatchimp is not configured.');
        }
        abort_if(!$client->mobile, 422, 'Client has no mobile number.');

        try {
            $data = $wc->fetchConversation($client->mobile);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        // Whatchimp returns {status, message, data?} — reject if envelope says fail.
        if (isset($data['status']) && (string) $data['status'] !== '1' && !isset($data['data']) && !isset($data['messages']) && !isset($data['conversation'])) {
            return response()->json([
                'message'  => $data['message'] ?? 'Whatchimp returned an error envelope',
                'provider' => $data,
            ], 502);
        }

        $list = $data['data']
            ?? $data['messages']
            ?? $data['conversation']
            ?? (is_array($data) && isset($data[0]) ? $data : []);

        $imported = 0;
        foreach ($list as $m) {
            if (!is_array($m)) continue;

            $externalId = $m['id'] ?? $m['message_id'] ?? $m['uuid'] ?? null;
            $body       = $m['message'] ?? $m['text'] ?? $m['body'] ?? null;
            $direction  = ($m['direction'] ?? $m['type'] ?? null);
            $direction  = in_array($direction, ['in', 'incoming', 'received'], true) ? 'in' : 'out';
            $sentAt     = $m['sent_at'] ?? $m['created_at'] ?? $m['timestamp'] ?? now();

            $dedupe = Message::query()
                ->where('client_id', $client->id)
                ->where('channel', 'whatsapp')
                ->when($externalId, fn ($q) => $q->where('meta->external_id', $externalId))
                ->when(!$externalId && $body, fn ($q) => $q->where('body', $body)->whereBetween('created_at', [now()->subDays(14), now()]))
                ->first();

            if ($dedupe) continue;

            Message::create([
                'client_id' => $client->id,
                'user_id'   => null,
                'channel'   => 'whatsapp',
                'direction' => $direction,
                'to_addr'   => $direction === 'out' ? $client->mobile : null,
                'from_addr' => $direction === 'in'  ? $client->mobile : null,
                'body'      => $body,
                'status'    => $direction === 'in' ? 'received' : 'sent',
                'sent_at'   => $sentAt,
                'meta'      => ['external_id' => $externalId, 'provider' => 'whatchimp', 'raw' => $m],
            ]);
            $imported++;
        }

        return response()->json(['imported' => $imported, 'total_seen' => count($list)]);
    }

    public function refreshMessageStatus(Request $request, Message $message, WhatchimpService $wc): JsonResponse
    {
        $externalId = $message->meta['external_id'] ?? null;
        if (!$externalId || !$wc->isConfigured()) {
            abort(422, 'No external message id, or Whatchimp not configured.');
        }

        try {
            $status = $wc->messageStatus($externalId);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        $patch = [];
        $state = $status['status'] ?? $status['state'] ?? null;
        if ($state === 'delivered' && !$message->delivered_at) $patch['delivered_at'] = now();
        if (in_array($state, ['read', 'opened'], true) && !$message->opened_at) $patch['opened_at'] = now();
        if ($state === 'failed' || $state === 'error') {
            $patch['status'] = 'failed';
            $patch['error']  = $status['reason'] ?? 'reported failed by Whatchimp';
        }
        if ($patch) $message->update($patch);

        return response()->json(['message' => $message->fresh(), 'provider_status' => $status]);
    }

    public function triggerBot(Request $request, Client $client, WhatchimpService $wc): JsonResponse
    {
        if (!$wc->isConfigured()) abort(422, 'Whatchimp is not configured.');
        $data = $request->validate(['bot_id' => 'required|string']);
        abort_if(!$client->mobile, 422, 'Client has no mobile number.');

        try {
            $resp = $wc->triggerBot($client->mobile, $data['bot_id']);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json(['ok' => true, 'provider' => $resp]);
    }

    /**
     * Bulk send to ad-hoc recipients (not in the CRM). Accepts a flat list
     * of emails (for channel=email) or phone numbers (sms/whatsapp).
     */
    public function sendAdhoc(Request $request, WhatsAppService $wa, BrevoService $br, AakashSmsService $sms, WhatchimpService $wc): JsonResponse
    {
        $data = $request->validate([
            'channel'      => ['required', Rule::in(['whatsapp', 'email', 'sms'])],
            'recipients'   => 'required|array|min:1|max:500',
            'recipients.*' => 'required|string|max:120',
            'template'     => 'nullable|string',
            'subject'      => 'nullable|string|max:200',
            'body'         => 'nullable|string',
            'params'       => 'array',
            'params.*'     => 'string',
        ]);

        $perm = match ($data['channel']) {
            'whatsapp' => 'whatsapp_content',
            'email'    => 'email_content',
            'sms'      => 'sms_content',
        };
        if (!$request->user()->hasPermission($perm)) {
            abort(403, "You do not have permission to send {$data['channel']}.");
        }

        $personalizer = app(MessagePersonalizer::class);

        $sent = 0; $failed = 0; $records = [];
        foreach ($data['recipients'] as $to) {
            $to = trim($to);
            if ($to === '') { $failed++; continue; }

            // Adhoc has no recipient model; we still substitute global {{params}}
            // and any auto values from `recipient` itself ({{email}} / {{phone}}).
            $autoCtx = $data['channel'] === 'email'
                ? ['email' => $to]
                : ['phone' => $to, 'mobile' => $to];
            $extra   = array_merge($autoCtx, $data['params'] ?? []);
            $body    = $personalizer->render($data['body'] ?? null,    null, $extra);
            $subject = $personalizer->render($data['subject'] ?? null, null, $extra);

            // SMS/WhatsApp: strip HTML; email keeps it.
            if ($data['channel'] !== 'email') {
                $body = $personalizer->toPlainText($body);
            }

            $record = Message::create([
                'user_id'    => $request->user()->id,
                'channel'    => $data['channel'],
                'direction'  => 'out',
                'to_addr'    => $to,
                'template'   => $data['template'] ?? null,
                'body'       => $body !== '' ? $body : null,
                'status'     => 'queued',
            ]);

            try {
                $resp = match ($data['channel']) {
                    'whatsapp' => $wc->isConfigured()
                        ? (!empty($data['template'])
                            ? $wc->sendTemplate($to, $data['template'], $data['params'] ?? [], null)
                            : $wc->sendText($to, $body))
                        : (!empty($data['template'])
                            ? $wa->sendTemplate($to, $data['template'], $data['params'] ?? [], null)
                            : $wa->sendText($to, $body)),
                    'email'    => $br->sendTransactionalEmail($to, $subject !== '' ? $subject : '(no subject)', $body),
                    'sms'      => $sms->isConfigured()
                        ? $sms->send($to, $body)
                        : $br->sendSms($to, $body),
                };
                $providerName = match ($data['channel']) {
                    'whatsapp' => $wc->isConfigured() ? 'whatchimp' : 'meta',
                    'email'    => 'brevo',
                    'sms'      => $sms->isConfigured() ? 'aakashsms' : 'brevo',
                };
                $providerBody = $resp['body'] ?? $resp;
                $rejected = is_array($providerBody) && array_key_exists('status', $providerBody) && (string) $providerBody['status'] === '0';

                if ($rejected) {
                    $record->update([
                        'status' => 'failed',
                        'error'  => (string) ($providerBody['message'] ?? 'rejected by provider'),
                        'meta'   => ['provider' => $providerName, 'response' => $resp],
                    ]);
                    $failed++;
                } else {
                    $externalId = is_array($providerBody)
                        ? ($providerBody['wa_message_id'] ?? $providerBody['message_id'] ?? $providerBody['id'] ?? null)
                        : null;
                    $record->update([
                        'status'  => 'sent',
                        'sent_at' => now(),
                        'meta'    => array_filter(['provider' => $providerName, 'response' => $resp, 'external_id' => $externalId]),
                    ]);
                    $sent++;

                    $rate = (float) (config('services.message_rates.' . $data['channel']) ?? 0);
                    if ($rate > 0) {
                        \App\Models\Expense::create([
                            'user_id'     => $request->user()->id,
                            'message_id'  => $record->id,
                            'category'    => $data['channel'],
                            'source'      => 'auto',
                            'quantity'    => 1,
                            'unit_amount' => $rate,
                            'amount'      => $rate,
                            'description' => ucfirst($data['channel']) . ' adhoc send via ' . $providerName,
                            'status'      => 'approved',
                            'approved_by' => $request->user()->id,
                            'approved_at' => now(),
                            'incurred_on' => now()->toDateString(),
                        ]);
                    }
                }
                $records[] = $record;
            } catch (\Throwable $e) {
                $record->update(['status' => 'failed', 'error' => $e->getMessage()]);
                $failed++;
                $records[] = $record;
            }
        }

        return response()->json(['sent' => $sent, 'failed' => $failed, 'records' => $records]);
    }

    public function clientThread(Request $request, Client $client): JsonResponse
    {
        $q = $client->messages()->with('user:id,name');
        if ($ch = $request->query('channel')) $q->where('channel', $ch);

        return response()->json([
            'client'   => $client->only(['id', 'name', 'email', 'mobile']),
            'messages' => $q->orderBy('id')->get(),
        ]);
    }

    public function omniInbox(): JsonResponse
    {
        // Unified inbox: clients + leads grouped with their latest message across channels.
        $clients = Client::query()
            ->leftJoin('messages', 'messages.client_id', '=', 'clients.id')
            ->select('clients.id', 'clients.name', 'clients.email', 'clients.mobile')
            ->selectRaw('MAX(messages.created_at) as last_msg_at')
            ->selectRaw('COUNT(messages.id) as msg_count')
            ->groupBy('clients.id', 'clients.name', 'clients.email', 'clients.mobile')
            ->orderByRaw('COALESCE(MAX(messages.created_at), clients.created_at) DESC')
            ->limit(100)
            ->get();

        return response()->json(['threads' => $clients]);
    }

    public function perUserUsage(): JsonResponse
    {
        $users = User::orderBy('name')->get(['id', 'name', 'email']);
        $rows = $users->map(function (User $u) {
            $sent = Message::where('user_id', $u->id)->where('status', 'sent');
            return [
                'id'       => $u->id,
                'name'     => $u->name,
                'email'    => $u->email,
                'email_sent'    => (clone $sent)->where('channel', 'email')->count(),
                'sms_sent'      => (clone $sent)->where('channel', 'sms')->count(),
                'whatsapp_sent' => (clone $sent)->where('channel', 'whatsapp')->count(),
                'failed'        => Message::where('user_id', $u->id)->where('status', 'failed')->count(),
            ];
        })->values();

        $totals = [
            'email_sent'    => (int) $rows->sum('email_sent'),
            'sms_sent'      => (int) $rows->sum('sms_sent'),
            'whatsapp_sent' => (int) $rows->sum('whatsapp_sent'),
            'failed'        => (int) $rows->sum('failed'),
        ];

        return response()->json(['rows' => $rows, 'totals' => $totals]);
    }
}
