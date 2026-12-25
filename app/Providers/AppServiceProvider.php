<?php

namespace App\Providers;

use App\Models\Passkey;
use App\Services\AniListClient;
use App\Services\FeatureFlagService;
use App\Support\ApiTokenLifetime;
use App\Support\ShareTags;
use GuzzleHttp\Client;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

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

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url')."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });

        // Per IP, and per email when the request has one. Passkey requests carry no
        // email: keyed by '' they would all share one bucket for the whole site.
        RateLimiter::for('auth', function (Request $request) {
            $email = $request->string('email')->lower()->toString();

            return array_values(array_filter([
                Limit::perMinute(config('auth.throttle_per_minute'))->by($request->ip()),
                $email !== '' ? Limit::perMinute(config('auth.throttle_per_minute'))->by('email:'.$email) : null,
            ]));
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('contact', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));

        $this->defineFeatureFlags();
    }

    private function defineFeatureFlags(): void
    {
        Feature::define('playlists', fn ($user) => false);
        Feature::define('studio-pages', fn ($user) => false);
        Feature::define('voice-actor-pages', fn ($user) => false);
        Feature::define('public-api', fn ($user) => false);
        Feature::define('picked-for-you', fn ($user) => false);
        Feature::define('episodes-tab', fn ($user) => true);
        Feature::define('landing-page', fn ($user) => false);
        Feature::define('ads', fn ($user) => false);
        Feature::define('company-pages', fn ($user) => false);
        Feature::define('error-pages', fn ($user) => false);
        Feature::define('anitrack-rating', fn ($user) => false);
        Feature::define('blog', fn ($user) => false);
    }
}
