<?php

namespace App\Http\Middleware;

use App\Services\Shorts\Module;
use Closure;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

class UseModule
{
    /**
     * A module page needs access to its module and selects it. A shared page needs one to have been selected,
     * which happens by itself for someone with a single module.
     */
    public function handle(Request $request, Closure $next, ?string $module = null): Response
    {
        $allowed = $request->user()->allowedModules();

        if ($module !== null) {
            abort_unless(in_array($module, $allowed, true), 403);

            // A background update from another tab must not switch the module being looked at.
            if (! Livewire::isLivewireRequest()) {
                Module::select($module);
            }

            return $next($request);
        }

        abort_if($allowed === [], 403);

        if (count($allowed) === 1) {
            Module::select($allowed[0]);
        } elseif (! in_array($request->session()->get('module'), $allowed, true)) {
            return redirect()->route('modules');
        }

        return $next($request);
    }
}
