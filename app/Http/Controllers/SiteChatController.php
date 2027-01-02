<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Services\SiteChat;
use App\Support\WebsiteKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /webhooks/leads/chat: one message from the chat on the website, signed by the website like its pickup requests. */
class SiteChatController extends Controller
{
    public function __invoke(Request $request, SiteChat $chat): JsonResponse
    {
        WebsiteKey::check($request);
        // The website's admin asks whether the two can talk.
        if ($request->boolean('check')) {
            return response()->json(['ok' => true, 'chat' => Agent::lead()->site_chat]);
        }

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
