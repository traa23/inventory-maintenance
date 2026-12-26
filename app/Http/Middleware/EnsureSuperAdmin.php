<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->aktif || $user->email !== User::SUPER_ADMIN_EMAIL) {
            abort(403, 'Akses ditolak. Fitur ini hanya dapat diakses oleh Administrator Utama ('.User::SUPER_ADMIN_EMAIL.').');
        }

        return $next($request);
    }
}
