<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /**
     * Hold people who signed in with a temporary password until they have chosen their own.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->must_change_password || $request->routeIs('password.change*', 'logout')) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, 'Ganti kata sandi sementara Anda terlebih dahulu.');
        }

        return redirect()->route('password.change', status: $request->isMethod('GET') ? 302 : 303);
    }
}
