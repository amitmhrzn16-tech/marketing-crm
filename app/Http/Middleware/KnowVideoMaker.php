<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Link;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Is this the studio computer? Only a hash of its key is kept here. */
class KnowVideoMaker
{
    public const NAME = 'video_maker';

    public function handle(Request $request, Closure $next): Response
    {
        $link = Link::named(self::NAME);
        $hash = (string) $link->setting('key_hash');
        if ($hash === '' || ! hash_equals($hash, hash('sha256', (string) $request->bearerToken()))) {
            return response()->json(['message' => 'This studio key is not valid, or was taken back.'], 401);
        }
        if (! $link->checked_at?->gt(now()->subSeconds(30))) {
            $link->update(['checked_at' => now()]);
        }

        return $next($request);
    }
}
