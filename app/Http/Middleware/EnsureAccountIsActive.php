<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) {
            abort(401);
        }

        if (!$request->user()->isActive()) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, 'Your employee account is inactive.');
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your employee account is inactive. Contact the administrator.',
            ]);
        }

        return $next($request);
    }
}
