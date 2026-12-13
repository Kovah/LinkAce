<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{

    public function handle(Request $request, Closure $next, $guard = null): mixed
    {
        if (Auth::guard($guard)->check()) {
            return redirect('/dashboard');
        }

        // This middleware runs on all Fortify routes for guests. If only SSO logins are allowed, password logins,
        // password resets and the following two-factor challenge must be refused here, not only hidden in the views.
        // The login page itself stays available, as it shows the SSO buttons or redirects to the provider.
        if (config('auth.sso.enabled') && config('auth.sso.regular_login_disabled') && !$request->routeIs('login')) {
            abort(404);
        }

        return $next($request);
    }
}
