<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option controls the default authentication "guard" and password
    | reset options for your application. You may change these defaults
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    /*
    |--------------------------------------------------------------------------
    | Single Sign On Settings
    |--------------------------------------------------------------------------
    */

    'sso' => [
        'enabled' => env('SSO_ENABLED', false),
        'registration_enabled' => env('SSO_REGISTRATION_ENABLED', true),
        // Require the provider to assert that it verified the email address before an
        // existing account may be linked. Disabled by default, as Azure, GitHub and
        // GitLab cannot supply the email_verified claim at all.
        'require_verified_email' => env('SSO_REQUIRE_VERIFIED_EMAIL', false),
        'regular_login_disabled' => env('REGULAR_LOGIN_DISABLED', false),
        'auto_redirect' => env('SSO_AUTO_REDIRECT', false),
        'providers' => [
            'auth0',
            'authentik',
            'azure',
            'cognito',
            'fusionauth',
            'google',
            'github',
            'gitlab',
            'keycloak',
            'oidc',
            'okta',
            'zitadel',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Login via Authentication Proxy
    |--------------------------------------------------------------------------
    |
    | Log in existing users with a header that is set by an authentication proxy,
    | e.g. Authelia, authentik or oauth2-proxy. LinkAce must only be reachable
    | through this proxy, and the proxy must always overwrite the header.
    | Otherwise, visitors could send it on their own and log in as any user.
    | The proxy should also remove variants with underscores, like Remote_User,
    | as PHP can not distinguish them from the real header.
    |
    */

    'proxy' => [
        'enabled' => env('PROXY_AUTH_ENABLED', false),
        'header' => env('PROXY_AUTH_HEADER', 'Remote-User'),
        // The user field that must match the header, either name or email
        'user_field' => env('PROXY_AUTH_USER_FIELD', 'name'),
        // Comma-separated IPs or subnets of the proxy. No login is possible if this is empty.
        'allowed_ips' => env('PROXY_AUTH_ALLOWED_IPS', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | here which uses session storage and the Eloquent user provider.
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | If you have multiple user tables or models you may configure multiple
    | sources which represent each model / table. These sources may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => App\Models\User::class,
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | You may specify multiple password reset configurations if you have more
    | than one user table or model in the application and you want to have
    | separate password reset settings based on the specific user types.
    |
    | The expire time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_resets',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the amount of seconds before a password confirmation
    | times out and the user is prompted to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => 10800,

];
