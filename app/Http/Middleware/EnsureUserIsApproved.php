<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps accounts out of the application until an administrator has approved them.
 */
class EnsureUserIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isApproved()) {
            abort_if($request->expectsJson(), 403);

            return redirect()->route('approval.pending');
        }

        return $next($request);
    }
}
