<?php

namespace App\Http\Middleware;

use App\Support\Modules;
use Closure;
use Illuminate\Http\Request;

/**
 * Route guard for a paid module's admin pages: `licensed.module:order_desk`.
 * A page the license doesn't include shows an upgrade notice instead; a
 * form post is sent back with the same message, so nothing is saved.
 */
class EnsureModuleLicensed
{
    public function handle(Request $request, Closure $next, string $module)
    {
        if (Modules::enabled($module)) {
            return $next($request);
        }

        $message = '"' . Modules::label($module) . '" is not included in your WSRetail license. Contact your provider to add it.';

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        if (!$request->isMethod('GET')) {
            return back()->with('error', $message);
        }

        return response()->view('admin.modules.locked', ['module' => $module], 403);
    }
}
