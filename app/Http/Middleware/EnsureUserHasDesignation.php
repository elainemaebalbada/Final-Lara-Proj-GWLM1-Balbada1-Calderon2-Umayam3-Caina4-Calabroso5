<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasDesignation
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$designations
    ): Response {
        $user = $request->user();

        abort_unless(
            $user
            && $user->isActive()
            && $user->isStaff()
            && in_array(
                $user->designation?->value,
                $designations,
                true
            ),
            403,
            'Your staff designation does not permit this operation.'
        );

        return $next($request);
    }
}
