<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\SiteChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /webhooks/leads/chat: one message from the chat on the website, signed by the website like its pickup requests. */
class SiteChatController extends Controller
{
    public function __invoke(Request $request, SiteChat $chat): JsonResponse
    {
        $secret = trim((string) config('services.website.leads_secret'));
        abort_if($secret === '', 503, 'The website is not connected yet.');
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Packrs-Signature')), 401, 'Wrong signature.');

        $d = $request->validate([
            'visitor' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{20,64}$/'],
            'text' => ['required', 'string', 'max:500'],
            'page' => ['nullable', 'string', 'max:190'],
        ]);
        $said = $chat->hear($d['visitor'], $d['text'], $d['page'] ?? null);
        abort_if($said === null, 503, 'The chat is switched off.');

        return response()->json($said);
    }
}
