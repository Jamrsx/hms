<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    /**
     * Keep users with a temporary password on the change-password page until they set their own.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || $user->must_change_password !== true
            || $request->routeIs('password.change', 'password.change.update', 'logout')) {
            return $next($request);
        }

        return redirect()->route('password.change');
    }
}
