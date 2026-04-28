<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_if(!$user, 401);

        $allowed = array_map(fn (string $r) => UserRole::from($r), $roles);

        abort_if(!$user->hasRole(...$allowed), 403, 'Forbidden for your role.');

        return $next($request);
    }
}
