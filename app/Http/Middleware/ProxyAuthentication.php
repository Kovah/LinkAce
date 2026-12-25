<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;

class ProxyAuthentication
{
    protected const SESSION_KEY = 'proxy_auth_login';

    /**
     * Log in the user named in a header, which is set by an authentication proxy like Authelia.
     * If there is no such user, the regular login is used.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (!$this->headerIsAllowed($request) || !setupCompleted()) {
            return $next($request);
        }

        $login = trim((string)$request->header(config('auth.proxy.header')));

        if ($login === '') {
            return $next($request);
        }

        if (Auth::check()) {
            $sessionLogin = $request->session()->get(self::SESSION_KEY);

            // Keep the session if it was started with a password or SSO, or if the user is still the same
            if ($sessionLogin === null || $sessionLogin === $login) {
                return $next($request);
            }

            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $field = config('auth.proxy.user_field') === 'email' ? 'email' : 'name';
        $user = User::notSystem()->where($field, $login)->first();

        if ($user !== null) {
            Auth::login($user);
            $request->session()->put(self::SESSION_KEY, $login);
        }

        return $next($request);
    }

    /**
     * Anyone who can reach LinkAce directly could send the header too. It is only accepted if the
     * direct sender of the request is listed. $request->ip() must not be used here, as it is taken
     * from X-Forwarded-For, and TRUSTED_PROXIES accepts any sender by default.
     *
     * @param Request $request
     * @return bool
     */
    protected function headerIsAllowed(Request $request): bool
    {
        if (config('auth.proxy.enabled') !== true) {
            return false;
        }

        $allowedIps = array_filter(array_map('trim', explode(',', (string)config('auth.proxy.allowed_ips'))));

        return IpUtils::checkIp((string)$request->server('REMOTE_ADDR'), $allowedIps);
    }
}
