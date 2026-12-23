<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The site's CSS inside the HTML on a first visit (card 6510). As a file it costs another
 * round trip before anything shows, 0.4 s on slow 3G.
 *
 * Once the page is up, lib/keepStyles.ts downloads the file into the browser's cache and
 * leaves its name in a cookie. From then on the page links to the file as usual, until a
 * deploy changes the name.
 */
final class PageStyles
{
    public const string COOKIE = 'styles';

    /** Swaps the app stylesheet's tags in what Vite printed for one <style>. */
    public static function firstVisitInline(HtmlString $viteTags, Request $request): HtmlString
    {
        $tags = $viteTags->toHtml();

        if (! preg_match('#<link rel="stylesheet" href="([^"]*/build/(assets/app-[\w-]+\.css))"[^>]*>#', $tags, $match)) {
            return $viteTags;
        }
        [$link, $url, $file] = $match;

        if ($request->cookie(self::COOKIE) === basename($file)) {
            return $viteTags;
        }

        $path = public_path("build/{$file}");
        $css = is_file($path) ? (string) file_get_contents($path) : '';
        // A file that can't be read, or could end the tag early, stays a link.
        if ($css === '' || Str::contains($css, '</style', ignoreCase: true)) {
            return $viteTags;
        }

        $tags = preg_replace('#<link rel="preload" as="style" href="'.preg_quote($url, '#').'"[^>]*>#', '', $tags);

        return new HtmlString(str_replace($link, '<style data-file="'.$url.'">'.$css.'</style>', $tags));
    }
}
