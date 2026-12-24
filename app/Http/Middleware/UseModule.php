<?php

namespace App\Http\Middleware;

use App\Services\Shorts\Module;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseModule
{
    /**
     * A module page selects its module. A shared page needs one to have been selected already.
     */
    public function handle(Request $request, Closure $next, ?string $module = null): Response
    {
        if ($module !== null) {
            Module::select($module);
        } elseif (! $request->session()->has('module')) {
            return redirect()->route('modules');
        }

        return $next($request);
    }
}
