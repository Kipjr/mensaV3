<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IsOperator
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if (!$user || (!$user->mensa_admin && !$user->service_user)) {
            abort(403);
        }

        if ($user->service_user) {
            $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));

            if (!in_array($request->ip(), $allowedIps, true)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                abort(403);
            }
        }

        return $next($request);
    }
}
