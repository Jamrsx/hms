<?php

namespace App\Support;

/**
 * Root-relative links, which work on whichever address the site is opened from.
 */
class LocalUrl
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = []): string
    {
        return route($name, $parameters, absolute: false);
    }

    /**
     * The same path on the current address, whatever site the stored link names. Leading slashes and
     * backslashes are reduced to one slash, because browsers read two of them as the start of another site.
     */
    public static function from(string $url): string
    {
        $parts = parse_url($url) ?: [];

        return '/'.ltrim($parts['path'] ?? '', '/\\')
            .(isset($parts['query']) ? "?{$parts['query']}" : '')
            .(isset($parts['fragment']) ? "#{$parts['fragment']}" : '');
    }
}
