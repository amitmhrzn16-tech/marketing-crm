<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\BirthdayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dashboard birthday reminders and the promotional SMS sent from them.
 * Delivery runs through aakashsms (BirthdayService), falling back to Brevo
 * SMS when no aakashsms token is set.
 */
class BirthdayController extends Controller
{
    /**
     * GET /api/birthdays?days=7
     *
     * Returns today's birthdays plus the upcoming window, the default
     * promotional template, and which SMS provider is wired up — enough for
     * the dashboard panel and the notification bell to render in one call.
     */
    public function index(Request $request, BirthdayService $birthdays): JsonResponse
    {
        $data = $request->validate([
            'days'    => 'sometimes|integer|min:0|max:365',
            'message' => 'sometimes|nullable|string|max:1000',
        ]);

        $days = $data['days'] ?? $birthdays->windowDays();
        $rows = $birthdays->upcoming($days, $data['message'] ?? null);

        return response()->json([
            'today'            => $rows->where('is_today', true)->values(),
            'upcoming'         => $rows->where('is_today', false)->values(),
            'window_days'      => $days,
            'default_message'  => $birthdays->defaultMessage(),
            'provider'         => $birthdays->provider(),
            'provider_ready'   => $birthdays->providerReady(),
            'can_send'         => (bool) $request->user()?->hasPermission('sms_content'),
            'pending_today'    => $rows->where('is_today', true)->where('already_greeted', false)->count(),
        ]);
    }

    /**
     * POST /api/birthdays/{client}/send
     * Body: { message?: string }
     */
    public function send(Request $request, Client $client, BirthdayService $birthdays): JsonResponse
    {
        $this->authorizeSms($request);

        $data = $request->validate([
            'message' => 'sometimes|nullable|string|max:1000',
        ]);

        try {
            $record = $birthdays->send($client, $data['message'] ?? null, $request->user());
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($record->status !== 'sent') {
            return response()->json([
                'message' => $record->error ?? 'SMS provider rejected the message.',
                'record'  => $record,
            ], 502);
        }

        return response()->json([
            'sent'   => 1,
            'record' => $record,
            'client' => $client->fresh(),
        ], 201);
    }

    /**
     * POST /api/birthdays/send
     * Body: { client_ids?: int[], message?: string, force?: bool }
     *
     * With no client_ids this sends to everyone whose birthday is today and
     * who hasn't been greeted yet this year.
     */
    public function sendToday(Request $request, BirthdayService $birthdays): JsonResponse
    {
        $this->authorizeSms($request);

        $data = $request->validate([
            'client_ids'   => 'sometimes|array|max:500',
            'client_ids.*' => 'integer|exists:clients,id',
            'message'      => 'sometimes|nullable|string|max:1000',
            'force'        => 'sometimes|boolean',
        ]);

        if (!empty($data['client_ids'])) {
            $clients = Client::whereIn('id', $data['client_ids'])->get();
        } else {
            $ids = $birthdays->today()->pluck('id');
            $clients = Client::whereIn('id', $ids)->get();
        }

        if ($clients->isEmpty()) {
            return response()->json(['sent' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => [], 'records' => []]);
        }

        $result = $birthdays->sendMany(
            $clients,
            $data['message'] ?? null,
            $request->user(),
            (bool) ($data['force'] ?? false),
        );

        return response()->json($result);
    }

    private function authorizeSms(Request $request): void
    {
        if (!$request->user()->hasPermission('sms_content')) {
            abort(403, 'You do not have permission to send SMS.');
        }
    }
}
