<?php

namespace App\Http\Middleware;

use App\Support\OutsideScripts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /** Pages whose form ends on the site of the app that is being connected. */
    public const SENDS_PEOPLE_ON = ['passport.authorizations.authorize', 'extension.connect'];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        app()->instance('csp-nonce', $nonce);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        // No X-Frame-Options here: Forge's nginx already sends SAMEORIGIN, two values
        // are invalid, and the CSP's frame-ancestors 'none' below is what browsers use
        // (card 5533). HSTS: a year, no includeSubDomains or preload yet.
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Horizon prints its own scripts and styles, so its policy only covers the rest (card 7164).
        $horizon = trim((string) config('horizon.path'), '/');
        if ($request->is($horizon, $horizon.'/*')) {
            $response->headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'none'");

            return $response;
        }

        $outside = $this->outsideScripts($response);
        $isLocal = app()->environment('local');

        // AdSense loads its ad code from several Google hosts and frames the
        // creatives from others. The nonce on the loader tag is propagated by
        // AdSense to the scripts it injects, so no 'unsafe-inline' is needed.
        // fundingchoicesmessages.google.com is Google's Privacy & messaging
        // consent message, which AdSense loads for EEA/UK visitors (card 4241).
        $adsense = ! $outside ? '' : 'https://pagead2.googlesyndication.com https://partner.googleadservices.com '
            .'https://tpc.googlesyndication.com https://googleads.g.doubleclick.net '
            .'https://www.googletagservices.com https://adservice.google.com '
            .'https://ep1.adtrafficquality.google https://ep2.adtrafficquality.google '
            .'https://fundingchoicesmessages.google.com';

        // Cloudflare Turnstile (contact form captcha) loads its widget script
        // from, and renders its challenge iframe on, this single host.
        $turnstile = 'https://challenges.cloudflare.com';

        $scriptSrc = $isLocal
            ? "script-src 'self' http://localhost:5173 'unsafe-inline' 'nonce-{$nonce}' {$adsense} {$turnstile}; "
            : "script-src 'self' 'nonce-{$nonce}'".($outside ? ' https://www.googletagmanager.com' : '')." {$adsense} {$turnstile}; ";

        // The Google Ads tag sends its page_view hits with fetch() to these two
        // hosts (/ccm/collect and /ccm/s/collect). Off since card 6403.
        $googleAds = config('analytics.ads_id') ? ' https://www.google.com https://ad.doubleclick.net' : '';

        $connectSrc = $isLocal
            ? "connect-src 'self' ws://localhost:5173 {$adsense}; "
            : "connect-src 'self'".($outside ? " https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com{$googleAds} {$adsense}" : '').'; ';

        $googleImages = $outside ? 'https://www.google-analytics.com https://*.google-analytics.com https://*.googletagmanager.com https://*.googlesyndication.com https://*.doubleclick.net https://www.google.com https://*.gstatic.com ' : '';
        $googleFrames = $outside ? "{$adsense} https://www.google.com " : '';

        // Chrome also holds the redirect after a form to this.
        $formAction = $request->routeIs(...self::SENDS_PEOPLE_ON) ? '' : "form-action 'self'; ";

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; "
            .$scriptSrc
            ."style-src 'self' 'unsafe-inline'; "
            ."img-src 'self' https://s4.anilist.co https://img.anilist.co https://img1.ak.crunchyroll.com https://i.ytimg.com {$googleImages}data:; "
            ."font-src 'self'; "
            .$connectSrc
            ."worker-src 'self' blob:; "
            ."frame-src https://www.youtube-nocookie.com https://www.dailymotion.com {$googleFrames}{$turnstile}; "
            .$formAction
            ."base-uri 'self'; "
            ."object-src 'none'; "
            ."frame-ancestors 'none'"
        );

        return $response;
    }

    private function outsideScripts(Response $response): bool
    {
        $view = $response->original ?? null;

        return ! $view instanceof View || OutsideScripts::allowedOn($view->getData()['page']['component'] ?? '');
    }
}
