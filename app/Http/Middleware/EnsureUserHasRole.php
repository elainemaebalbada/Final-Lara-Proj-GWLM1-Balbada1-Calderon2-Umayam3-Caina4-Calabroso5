<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$roles
    ): Response {
        $user = $request->user();

        abort_unless(
            $user
            && $user->isActive()
            && in_array($user->role?->value, $roles, true),
            403,
            'You are not authorized to access this resource.'
        );

        return $next($request);
    }
}
