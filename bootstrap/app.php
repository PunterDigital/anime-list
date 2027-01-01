<?php

use App\Http\Middleware\AuthenticateSession;
use App\Http\Middleware\ClearStoredPages;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureFeatureActive;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsurePasswordRecentlyConfirmed;
use App\Http\Middleware\EnsurePublicApiEnabled;
use App\Http\Middleware\EnsureTokenCan;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OwnDocument;
use App\Http\Middleware\RecordAdminActions;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleFailedSignIns;
use App\Http\Middleware\TrackSanctumTokenUsage;
use App\Http\Middleware\VisitorAddressFromCloudflare;
use App\Support\ErrorPageProps;
use App\Support\PageStyles;
use App\Support\SiteHosts;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/mcp.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Cloudflare's ranges are in config/trustedproxy.php (card 5703). Only the
        // client IP and scheme are taken from it; Cloudflare passes X-Forwarded-Host through.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Only our own names, so no link is built with another one (card 7158).
        $middleware->trustHosts(at: fn () => SiteHosts::patterns(request()), subdomains: false);

        // Before TrustProxies: the visitor's address comes from the header that
        // Cloudflare sets itself (card 8379).
        $middleware->prepend(VisitorAddressFromCloudflare::class);

        // Written by lib/keepStyles.ts, so it isn't encrypted (card 6510).
        $middleware->encryptCookies(except: [PageStyles::COOKIE]);

        // AuthenticateSession: a password change or reset signs every other
        // browser out, since its session's password hash no longer matches (card 5529).
        $middleware->web(prepend: [
            // Outermost, so Inertia's 409 carries it too (card 6475).
            ClearStoredPages::class,
        ], append: [
            AuthenticateSession::class,
            HandleInertiaRequests::class,
            SecurityHeaders::class,
            OwnDocument::class,
        ]);

        // Safe only because /api/v1 accepts bearer tokens alone (sanctum.guard is [], card 5528).
        $middleware->preventRequestForgery(except: [
            'api/v1/*',
        ]);

        // A wrong bearer token has to count too (card 7157).
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ThrottleFailedSignIns::class);

        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
            'admin' => EnsureIsAdmin::class,
            'admin.recorded' => RecordAdminActions::class,
            'role' => EnsureUserHasRole::class,
            'public-api' => EnsurePublicApiEnabled::class,
            'feature' => EnsureFeatureActive::class,
            'throttle.failed' => ThrottleFailedSignIns::class,
            'token.can' => EnsureTokenCan::class,
            'track-token-usage' => TrackSanctumTokenUsage::class,
            'password.recent' => EnsurePasswordRecentlyConfirmed::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        // Apps talk to these, whatever they say they accept (card 7046).
        $forApps = fn (Request $request) => $request->is('mcp', 'oauth/token', 'oauth/register', '.well-known/oauth-*', 'extension/token');
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $forApps($request) || $request->expectsJson());

        // Somebody else's name (card 7158): a plain answer, since a page of ours would be full of links.
        $exceptions->render(fn (HttpExceptionInterface $e) => $e->getPrevious() instanceof SuspiciousOperationException
            ? response('This site has another address.', 400, ['Content-Type' => 'text/plain'])
            : null);

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) use ($forApps) {
            if (! in_array($response->getStatusCode(), [403, 404, 419, 451, 500, 503])) {
                return $response;
            }

            // JSON / API clients should receive JSON errors rather than the
            // Inertia error page.
            if ($request->expectsJson() || $request->is('api/*') || $forApps($request)) {
                return $response;
            }

            if (! app()->bound('csp-nonce')) {
                $nonce = base64_encode(random_bytes(16));
                app()->instance('csp-nonce', $nonce);
                Vite::useCspNonce($nonce);
            }

            return Inertia::render('ErrorPage', ErrorPageProps::for($request, $response->getStatusCode()))
                ->toResponse($request)
                ->setStatusCode($response->getStatusCode());
        });
    })->create();
