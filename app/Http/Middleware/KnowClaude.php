<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\ClaudeLink;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Whose connector is it? The key is read from a header, never from the address, which logs keep. */
class KnowClaude
{
    public function handle(Request $request, Closure $next): Response
    {
        $link = ClaudeLink::by($request->bearerToken() ?: $request->header('X-Api-Key') ?: $request->header('X-Auth-Token'));
        // Only an admin has one. Somebody who stopped being one has none any more.
        if ($link?->user?->role !== UserRole::Admin) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'This connector key is not valid, or was taken back.']], 401);
        }
        if (! $link->last_used_at?->gt(now()->subMinute())) {
            $link->update(['last_used_at' => now()]);
        }
        $request->attributes->set('claude_link', $link);

        return $next($request);
    }
}
