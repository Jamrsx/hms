<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWebAccess
{
    /**
     * Sign out inactive users and housekeepers, whatever way they authenticated (e.g. passkey).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $request->routeIs('logout')) {
            return $next($request);
        }

        if ($user->is_active && ! $user->isHousekeeper()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => __("This account can't sign in to the web app."),
        ]);
    }
}
