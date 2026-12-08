<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;

class RequireOperator
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && ($user->mensa_admin || $user->service_user), 403);

        if ($user->service_user) {
            $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));
            abort_unless(in_array($request->ip(), $allowedIps, true), 403);
        }

        return $next($request);
    }
}
