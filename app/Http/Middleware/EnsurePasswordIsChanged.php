<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user, 401);

        if ($user->requiresPasswordChange()) {
            if ($request->expectsJson()) {
                abort(403, 'You must change your temporary password.');
            }

            return redirect()->route('password.change.required');
        }

        return $next($request);
    }
}
