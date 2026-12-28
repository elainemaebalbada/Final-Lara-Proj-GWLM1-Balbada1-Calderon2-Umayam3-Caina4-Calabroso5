<?php

namespace App\Http\Middleware;

use App\Support\WaterOperationsAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWaterOperationsAccess
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {
        abort_unless(
            WaterOperationsAccess::allows(
                $request->user(),
                $permission
            ),
            403,
            'You are not authorized to perform this operation.'
        );

        return $next($request);
    }
}
