<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Link;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The keys typed on Connections, in place before anything asks for one. */
class UseSavedKeys
{
    public function handle(Request $request, Closure $next): Response
    {
        Link::useSaved();

        return $next($request);
    }
}
