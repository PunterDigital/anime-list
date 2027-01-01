<?php

namespace App\Support;

/**
 * Links in emails: built from APP_URL, never from the request's Host header, and always https
 * on the live site, because Forge's APP_URL says http:// (card 6669).
 */
class SiteUrl
{
    /** @param  array<string, mixed>  $parameters */
    public static function route(string $name, array $parameters = []): string
    {
        return self::base().route($name, $parameters, absolute: false);
    }

    /** The site's address without a slash at the end. */
    public static function base(): string
    {
        $root = rtrim((string) config('app.url'), '/');

        if (app()->isProduction()) {
            $root = preg_replace('#^http://#', 'https://', $root);
        }

        return $root;
    }
}
