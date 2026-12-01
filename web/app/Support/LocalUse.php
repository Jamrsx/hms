<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Whether this copy runs on a developer's own machine: both the environment and APP_URL must be local.
 *
 * A live server left on the example settings also passes, so nothing that depends on this may be a fixed secret.
 */
class LocalUse
{
    public static function isActive(): bool
    {
        return app()->environment('local') && self::isLocalAddress((string) config('app.url'));
    }

    private static function isLocalAddress(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (! in_array(Str::lower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        $host = Str::lower($parts['host'] ?? '');

        if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return true;
        }

        // One or more complete labels before the ending: no empty labels, backslashes or trailing dot.
        return preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:localhost|test)\z/', $host) === 1;
    }
}
