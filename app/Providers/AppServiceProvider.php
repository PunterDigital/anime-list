<?php

namespace App\Providers;

use App\Models\Passkey;
use App\Rules\NotCommonPassword;
use App\Services\AniListClient;
use App\Services\AuditTrail;
use App\Services\FeatureFlagService;
use App\Support\ApiTokenLifetime;
use App\Support\ClientNetwork;
use App\Support\ConnectedApps;
use App\Support\EmailProof;
use App\Support\ShareTags;
use App\Support\SiteUrl;
use App\Support\TooManyTries;
use Carbon\CarbonInterval;
use GuzzleHttp\Client;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passkeys\Passkeys;
use Laravel\Passport\Passport;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // AniTrack's own passkey routes (routes/web.php) use laravel/passkeys' actions.
        Passkeys::ignoreRoutes();
        Passkeys::usePasskeyModel(Passkey::class);

        // Only the OAuth routes that /mcp needs exist (routes/mcp.php, card 7046).
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;

        $this->app->scoped(FeatureFlagService::class);
        $this->app->scoped(ShareTags::class);

        $this->app->singleton(AniListClient::class, function ($app) {
            $guzzle = new Client([
                'base_uri' => config('anilist.endpoint'),
                'timeout' => config('anilist.http.timeout'),
                'connect_timeout' => config('anilist.http.connect_timeout'),
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
            ]);

            return new AniListClient(
                http: $guzzle,
                requestsPerMinute: config('anilist.rate_limit.requests_per_minute'),
                maxRetries: config('anilist.retry.max_attempts'),
                backoffBase: config('anilist.retry.backoff_base_seconds'),
                rateLimitBackoff: config('anilist.retry.rate_limit_backoff_seconds'),
                serviceUnavailableBackoff: config('anilist.retry.service_unavailable_backoff_seconds'),
                storeRawResponses: config('anilist.sync.store_raw_responses'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        // Tokens unused for half a year stop working (card 5529).
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid) => $isValid && ApiTokenLifetime::isActive($token),
        );

        $this->configureMcp();
        AuditTrail::listen();

        // Sign-up, password change and reset (card 6689).
        Password::defaults(fn () => Password::min(8)->rules([new NotCommonPassword]));

        ResetPassword::createUrlUsing(fn (object $notifiable, string $token): string => SiteUrl::route('password.reset', [
            'token' => $token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]));

        $email = fn (Request $request): string => is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : '';

        // Per IP, and per email when the request has one. Passkey requests carry no
        // email: keyed by '' they would all share one bucket for the whole site.
        // The one per email only slows down guesses from many addresses at once: it is wide and counts
        // failed tries only, so nobody is kept out by somebody else's tries (card 7157).
        RateLimiter::for('auth', fn (Request $request) => array_values(array_filter([
            Limit::perMinute(config('auth.throttle_per_minute'))->by(ClientNetwork::of($request->ip()))->response(TooManyTries::response(...)),
            $email($request) !== ''
                ? Limit::perMinute(config('auth.throttle_per_minute') * 6)
                    ->by('email:'.$email($request))
                    ->after(fn (Response $response) => $response->getStatusCode() >= 400
                        || ($request->hasSession() && $request->session()->has('errors')))
                    ->response(TooManyTries::response(...))
                : null,
        ])));

        // Every opened login page asks for a passkey challenge (card 6695). That is no try at
        // signing in, so it has its own, wider limit; the sign-in itself is under `auth`.
        RateLimiter::for('passkey-options', fn (Request $request) => Limit::perMinute(config('auth.throttle_per_minute') * 6)->by(ClientNetwork::of($request->ip())));

        // The Chrome extension swapping its one-time code for a token (card 7098).
        RateLimiter::for('extension-token', fn (Request $request) => Limit::perMinute(config('auth.throttle_per_minute') * 2)->by(ClientNetwork::of($request->ip())));

        // Reset emails (card 6669) don't count as sign-in tries: someone who has just used those
        // up is the one who needs this. Nobody is refused because of the address (card 7157): while it
        // has a link that works, no second one is sent (`throttle` in config/auth.php).
        RateLimiter::for('password-email', fn (Request $request) => Limit::perMinute(config('auth.throttle_per_minute'))
            ->by(ClientNetwork::of($request->ip()))
            ->response(TooManyTries::response(...)));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(config('auth.throttle_per_minute'))
            ->by(ClientNetwork::of($request->ip()))
            ->response(TooManyTries::response(...)));

        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(6)
            ->by($request->user()?->id ?: ClientNetwork::of($request->ip()))
            ->response(TooManyTries::response(...)));

        // Forms in Settings that check the current password (card 7132). They share one count, so
        // three forms don't give a stranger at an open browser three times the guesses. Saving the
        // profile without a password is no guess.
        RateLimiter::for('current-password', fn (Request $request) => $request->filled('current_password') || $request->filled('password')
            ? Limit::perMinute(6)->by($request->user()?->id ?: ClientNetwork::of($request->ip()))->response(TooManyTries::response(...))
            : Limit::none());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: ClientNetwork::of($request->ip())));

        RateLimiter::for('contact', fn (Request $request) => Limit::perMinute(5)
            ->by($request->user()?->id ?: ClientNetwork::of($request->ip()))
            ->response(TooManyTries::response(...)));

        // A few wrong files and a second list fit in this (card 7120). The page shows the message.
        foreach (['import-upload', 'import-confirm'] as $limiter) {
            RateLimiter::for($limiter, fn (Request $request) => Limit::perMinutes(10, 10)
                ->by($request->user()?->id ?: ClientNetwork::of($request->ip()))
                ->response(fn (Request $request, array $headers) => response()->json(
                    ['message' => TooManyTries::message((int) ($headers['Retry-After'] ?? 600))],
                    429,
                    $headers,
                )));
        }

        $this->defineFeatureFlags();
    }

    /** Signing in to /mcp (card 7046). */
    private function configureMcp(): void
    {
        Passport::tokensExpireIn(CarbonInterval::hours(ConnectedApps::ACCESS_HOURS));
        Passport::refreshTokensExpireIn(CarbonInterval::days(ConnectedApps::UNUSED_DAYS));
        // Only the first is in the metadata, so apps ask for that one; the person can pick read-only
        // on the page that approves them (NarrowAppAccess, card 7145).
        Passport::tokensCan([
            Registrar::OAUTH_SCOPE => 'Read and change the list',
            ConnectedApps::READ_SCOPE => 'Read the list',
        ]);
        // What an app gets that asks for no scope.
        Passport::setDefaultScope(Registrar::OAUTH_SCOPE);

        Passport::authorizationView(function (array $data) {
            $redirectUri = (string) ($data['request']->query('redirect_uri') ?? $data['client']->redirect_uris[0] ?? '');
            $host = ConnectedApps::host($redirectUri);

            return Inertia::render('ConnectAppPage', [
                'app' => [
                    'name' => $data['client']->name,
                    'host' => $host,
                    'local' => $host === ConnectedApps::LOCAL,
                ],
                'canChange' => collect($data['scopes'])->contains('id', Registrar::OAUTH_SCOPE),
                'account' => $data['user']->email,
                'authToken' => $data['authToken'],
                'csrfToken' => csrf_token(),
                'action' => route('passport.authorizations.approve', absolute: false),
            ])->toResponse($data['request']);
        });

        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: ClientNetwork::of($request->ip())));
        // Per address: Claude and ChatGPT sign everybody in from a few of theirs. An app registers
        // once per person, and every registration is a row (card 7157).
        RateLimiter::for('mcp-sign-in', fn (Request $request) => $request->is('oauth/register')
            ? Limit::perHour(60)->by('register:'.ClientNetwork::of($request->ip()))
            : Limit::perMinute(120)->by(ClientNetwork::of($request->ip())));

        // Requests without a working token (card 7157). An app's token ends every hour, and the
        // request that finds out counts, so the shared addresses of Claude and ChatGPT need room.
        $failed = fn (int $perMinute) => fn (Request $request) => Limit::perMinute($perMinute)
            ->by(ClientNetwork::of($request->ip()))
            ->after(fn (Response $response) => $response->getStatusCode() === 401);
        RateLimiter::for('failed-api', $failed(120));
        RateLimiter::for('failed-mcp', $failed(600));
    }

    private function defineFeatureFlags(): void
    {
        Feature::define('playlists', fn ($user) => false);
        // Card 6682: several genres, formats and statuses, and a range of years on /anime.
        Feature::define('multi-filters', fn ($user) => false);
        Feature::define('studio-pages', fn ($user) => false);
        Feature::define('voice-actor-pages', fn ($user) => false);
        Feature::define('public-api', fn ($user) => false);
        Feature::define('picked-for-you', fn ($user) => false);
        Feature::define('episodes-tab', fn ($user) => true);
        Feature::define('landing-page', fn ($user) => false);
        // Card 8607: the front page for visitors starts with anime and has /welcome's text below it.
        Feature::define('one-front-page', fn ($user) => false);
        Feature::define('ads', fn ($user) => false);
        Feature::define('company-pages', fn ($user) => false);
        Feature::define('error-pages', fn ($user) => false);
        Feature::define('anitrack-rating', fn ($user) => false);
        Feature::define('blog', fn ($user) => false);
        Feature::define('continue-watching', fn ($user) => false);
        Feature::define('account-deletion', fn ($user) => false);
        // Card 7037: /stats, totals from everyone's lists.
        Feature::define('site-stats', fn ($user) => false);
        // Card 7113: sign-ins and changed passwords in the audit trail. Only "everyone" turns it on.
        Feature::define(AuditTrail::FLAG, fn ($user) => false);
        // Card 7150: new sign-ups and new addresses open a link first. For everyone or nobody, not per person.
        Feature::define(EmailProof::FLAG, fn ($user) => false);
    }
}
