<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminAnimeController;
use App\Http\Controllers\Admin\AdminBlogImageController;
use App\Http\Controllers\Admin\AdminBlogPostController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminFeatureFlagController;
use App\Http\Controllers\Admin\AdminJobObservabilityController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\AnimeController;
use App\Http\Controllers\Api\V1\AnimeController as ApiAnimeController;
use App\Http\Controllers\Api\V1\AuthController as ApiAuthController;
use App\Http\Controllers\Api\V1\CatalogueController as ApiCatalogueController;
use App\Http\Controllers\Api\V1\ListController as ApiListController;
use App\Http\Controllers\Api\V1\PersonController as ApiPersonController;
use App\Http\Controllers\Api\V1\PlaylistController as ApiPlaylistController;
use App\Http\Controllers\Api\V1\SearchController as ApiSearchController;
use App\Http\Controllers\Api\V1\StudioController as ApiStudioController;
use App\Http\Controllers\Api\V1\UserController as ApiUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BlogFeedController;
use App\Http\Controllers\BlogImageController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DevelopersController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\ExtensionSignInController;
use App\Http\Controllers\FilterOptionsController;
use App\Http\Controllers\HowItWorksController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeasonalController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SiteStatsController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\TopAnimeController;
use App\Http\Controllers\UserListController;
use App\Http\Controllers\VersionController;
use App\Http\Controllers\WelcomeController;
use App\Models\Anime;
use App\Support\BlogImages;
use App\Support\QueryText;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Sitemap
Route::get('/sitemap.xml', SitemapController::class);

// What's deployed (card 4453). Outside the web group: no session, no cookies.
Route::get('/version', VersionController::class)
    ->withoutMiddleware('web')
    ->name('version');

// Blog images (card 4480), served from the public disk. Outside the web
// group like /version: no session, no cookies.
Route::get('/media/blog/{path}', BlogImageController::class)
    ->where('path', BlogImages::ROUTE_PATTERN)
    ->withoutMiddleware('web')
    ->name('blog.image');

// Blog (card 4481). BlogController checks the `blog` flag (admins always
// see the pages, drafts included). The feed is for guests only, outside the
// web group: no session, no cookies.
Route::get('/blog/feed.xml', BlogFeedController::class)
    ->withoutMiddleware('web')
    ->name('blog.feed');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('blog.show');

// Public pages
Route::get('/', [DiscoverController::class, 'index'])->name('home');
Route::get('/welcome', WelcomeController::class)->name('welcome');
Route::get('/anime', [AnimeController::class, 'index'])->name('anime.index');
Route::get('/anime/{id}', function (int $id) {
    $anime = Anime::find($id);
    if (! $anime) {
        abort(404);
    }

    return redirect()->route('anime.show', $anime, 301);
})->where('id', '[0-9]+');
Route::get('/anime/al/{anilistId}', [AnimeController::class, 'showByAnilistId'])->where('anilistId', '[0-9]+')->name('anime.show.anilist');
Route::get('/anime/{anime:slug}', [AnimeController::class, 'show'])->name('anime.show');
Route::get('/seasonal', [SeasonalController::class, 'index'])->name('seasonal');
Route::get('/schedule', ScheduleController::class)->name('schedule');
Route::get('/search', function (Request $request) {
    $params = [];
    $q = QueryText::from($request, 'q');
    if ($q !== '') {
        $params['filter[search]'] = $q;
    }

    return redirect()->route('anime.index', $params, 301);
})->name('search');
Route::get('/terms', fn () => Inertia::render('TermsPage'))->name('terms');
Route::get('/privacy', fn () => Inertia::render('PrivacyPage'))->name('privacy');
Route::get('/developers', [DevelopersController::class, 'index'])->name('developers');
Route::get('/alternatives', fn () => Inertia::render('AlternativesPage'))->name('alternatives');
Route::get('/top', [TopAnimeController::class, 'rated'])->name('top.rated');
Route::get('/top/popular', [TopAnimeController::class, 'popular'])->name('top.popular');

// Card 7037: site-wide totals from everyone's lists.
Route::get('/stats', SiteStatsController::class)->middleware('feature:site-stats')->name('stats');

// Company pages — gated behind the `company-pages` Pennant flag.
Route::middleware('feature:company-pages')->group(function () {
    Route::get('/about', AboutController::class)->name('about');
    Route::get('/how-it-works', HowItWorksController::class)->name('how-it-works');
    Route::get('/contact', [ContactController::class, 'show'])->name('contact');
    Route::post('/contact', [ContactController::class, 'store'])
        ->middleware('throttle:contact')
        ->name('contact.store');
});

// Discover is now the home page; keep /discover as a permanent redirect for old links.
Route::permanentRedirect('/discover', '/');
Route::get('/api/discover/mood/{slug}', [DiscoverController::class, 'mood'])
    ->middleware('throttle:api')
    ->where('slug', '[a-z0-9-]+')
    ->name('api.discover.mood');

// JSON search endpoint
Route::get('/api/anime/filters', FilterOptionsController::class)->middleware('throttle:api')->name('api.anime.filters');
Route::get('/api/search', SearchController::class)->middleware('throttle:api')->name('api.search');

// Public playlist
Route::get('/playlist/{playlist:slug}', [PlaylistController::class, 'show'])->name('playlist.show');

// Studios & producers
Route::get('/studios', [StudioController::class, 'index'])->name('studios.index');
Route::get('/studios/{studio:slug}', [StudioController::class, 'show'])->name('studios.show');
Route::get('/producers', [StudioController::class, 'producersIndex'])->name('producers.index');
Route::get('/producers/{studio:slug}', [StudioController::class, 'producerShow'])->name('producers.show');

// Voice actors / people
Route::get('/people', [PeopleController::class, 'index'])->name('people.index');
Route::get('/people/{person:slug}', [PeopleController::class, 'show'])->name('people.show');

// Public profile
Route::get('/user/{user:username}/list', [ProfileController::class, 'list'])->name('profile.list');
Route::get('/user/{user:username}/list/entries', [ProfileController::class, 'listEntries'])->middleware('throttle:api')->name('profile.list.entries');
Route::get('/user/{user:username}', [ProfileController::class, 'show'])->name('profile.show');

// Guest-only (auth)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:auth');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:auth');

    Route::get('/passkeys/login/options', [PasskeyController::class, 'loginOptions'])
        ->middleware('throttle:passkey-options')
        ->name('passkeys.login.options');
    Route::post('/passkeys/login', [PasskeyController::class, 'login'])
        ->middleware('throttle:auth')
        ->name('passkeys.login');

    // Bringing a closed account back (card 6697). No flag: whoever closed one can always do this.
    Route::get('/restore-account', [AccountController::class, 'showRestore'])->name('account.restore');
    // An account that an admin deleted can't come back, only its data can be downloaded (card 6933).
    Route::get('/restore-account/download', [AccountController::class, 'download'])->middleware('throttle:auth')->name('account.download');
    Route::post('/restore-account', [AccountController::class, 'restore'])->middleware('throttle:auth')->name('account.restore.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-email')
        ->name('password.email');
});

// Card 6669. Not guest-only: the link in the email may open in a browser that is still signed in.
Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
Route::post('/reset-password', [NewPasswordController::class, 'store'])
    ->middleware('throttle:password-reset')
    ->name('password.store');

// Card 7150 (flag email-verification). Not for one kind of visitor: the link may open in a browser that isn't signed in.
Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])->whereNumber('id')->middleware('throttle:account')->name('verification.verify');
Route::middleware('auth')->group(function () {
    Route::post('/verify-email', [EmailVerificationController::class, 'send'])->middleware('throttle:account')->name('verification.send');
    Route::delete('/settings/pending-email', [EmailVerificationController::class, 'cancelChange'])->name('settings.pending-email.destroy');
});

// Signing in to the Chrome extension (card 7098). Guests are sent to the login page by the controller.
Route::get('/extension/connect', [ExtensionSignInController::class, 'show'])->middleware('verified')->name('extension.connect');
Route::post('/extension/connect', [ExtensionSignInController::class, 'approve'])->middleware(['auth', 'verified'])->name('extension.approve');
// The extension itself calls this one: no session, no cookies.
Route::post('/extension/token', [ExtensionSignInController::class, 'token'])
    ->withoutMiddleware('web')
    ->middleware('throttle:extension-token')
    ->name('extension.token');

// Where password managers send someone who wants to change their password.
Route::redirect('/.well-known/change-password', '/settings');

// Authenticated
Route::middleware('auth')->group(function () {
    Route::get('/list', [UserListController::class, 'index'])->name('list');
    Route::get('/list/export', [UserListController::class, 'export'])->name('list.export');

    Route::prefix('api/list')->middleware('throttle:api')->name('api.list.')->group(function () {
        Route::post('/', [UserListController::class, 'store'])->name('store');
        Route::patch('/{entry}', [UserListController::class, 'update'])->name('update');
        Route::delete('/{entry}', [UserListController::class, 'destroy'])->name('destroy');
        Route::post('/{entry}/restore', [UserListController::class, 'restore'])->withTrashed()->name('restore');
    });

    Route::get('/import', [ImportController::class, 'show'])->name('import');
    Route::post('/import/upload', [ImportController::class, 'upload'])->middleware('throttle:import-upload')->name('import.upload');
    Route::post('/import/confirm', [ImportController::class, 'confirm'])->middleware('throttle:import-confirm')->name('import.confirm');
    Route::get('/import/status', [ImportController::class, 'status'])->name('import.status');

    Route::get('/playlists', [PlaylistController::class, 'index'])->name('playlists.index');
    Route::get('/playlists/create', [PlaylistController::class, 'create'])->name('playlists.create');
    Route::get('/playlists/{playlist:slug}/edit', [PlaylistController::class, 'edit'])->name('playlists.edit');

    Route::prefix('api/playlists')->middleware('throttle:api')->name('api.playlists.')->group(function () {
        Route::post('/', [PlaylistController::class, 'store'])->name('store');
        Route::patch('/{playlist:id}', [PlaylistController::class, 'update'])->name('update');
        Route::delete('/{playlist:id}', [PlaylistController::class, 'destroy'])->name('destroy');
        Route::post('/{playlist:id}/items', [PlaylistController::class, 'addItem'])->name('items.store');
        Route::patch('/{playlist:id}/items/{item}', [PlaylistController::class, 'updateItem'])->name('items.update');
        Route::delete('/{playlist:id}/items/{item}', [PlaylistController::class, 'removeItem'])->name('items.remove');
        Route::patch('/{playlist:id}/reorder', [PlaylistController::class, 'reorder'])->name('reorder');
    });

    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
    Route::patch('/settings/profile', [SettingsController::class, 'updateProfile'])
        ->middleware('throttle:current-password')
        ->name('settings.profile');
    Route::patch('/settings/list-visibility', [SettingsController::class, 'updateListVisibility'])->name('settings.list-visibility');
    Route::patch('/settings/timezone', [SettingsController::class, 'updateTimezone'])->name('settings.timezone');
    Route::patch('/settings/password', [SettingsController::class, 'updatePassword'])
        ->middleware('throttle:current-password')
        ->name('settings.password');
    Route::post('/settings/confirm-password', [SettingsController::class, 'confirmPassword'])
        ->middleware('throttle:current-password')
        ->name('settings.confirm-password');
    Route::delete('/settings/api-tokens/{token}', [SettingsController::class, 'destroyApiToken'])->whereNumber('token')->name('settings.api-tokens.destroy');

    // An AI app that was connected at /oauth/authorize (card 7046).
    Route::delete('/settings/connected-apps/{client}', [SettingsController::class, 'disconnectApp'])->whereUuid('client')->name('settings.connected-apps.destroy');

    // Adding a passkey needs a recently confirmed password (card 5529), and so does an API token (card 7145).
    Route::middleware(['verified', 'password.recent'])->group(function () {
        Route::post('/settings/api-tokens', [SettingsController::class, 'createApiToken'])->name('settings.api-tokens.store');
        Route::get('/settings/passkeys/options', [PasskeyController::class, 'registerOptions'])->name('settings.passkeys.options');
        Route::post('/settings/passkeys', [PasskeyController::class, 'register'])->name('settings.passkeys.store');
    });
    Route::patch('/settings/passkeys/{passkey}', [PasskeyController::class, 'update'])->name('settings.passkeys.update');
    Route::delete('/settings/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->name('settings.passkeys.destroy');

    // Card 6697, behind the account-deletion flag.
    Route::middleware('throttle:account')->group(function () {
        Route::post('/settings/account/close', [AccountController::class, 'close'])->name('settings.account.close');
        Route::get('/settings/account/passkey-options', [AccountController::class, 'passkeyOptions'])->name('settings.account.passkey-options');
        Route::post('/settings/account/close-with-passkey', [AccountController::class, 'closeWithPasskey'])->name('settings.account.close-with-passkey');
    });

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

// Public API v1 — consumed by the Chrome extension and third-party integrations.
// Gated behind the `public-api` Pennant flag so it can be rolled out per user.
Route::prefix('api/v1')->name('api.v1.')->middleware('throttle:api')->group(function () {
    // Token issuance (credentials → bearer token). Stricter rate limiting to
    // deter credential stuffing.
    Route::post('/auth/token', [ApiAuthController::class, 'issueToken'])
        ->middleware('throttle:auth')
        ->name('auth.token');

    // All remaining endpoints require a Sanctum bearer token AND the feature
    // flag to be active for the authenticated user.
    Route::middleware(['throttle.failed:failed-api', 'auth:sanctum', 'public-api', 'track-token-usage'])->group(function () {
        // Token management
        // The other tokens are for one that may change things; any token can end itself (card 7145).
        Route::get('/auth/tokens', [ApiAuthController::class, 'listTokens'])->middleware('token.can:list:write')->name('auth.tokens.index');
        Route::delete('/auth/token', [ApiAuthController::class, 'revokeCurrentToken'])->name('auth.token.revoke');
        Route::delete('/auth/tokens/{token}', [ApiAuthController::class, 'revokeToken'])
            ->whereNumber('token')
            ->middleware('token.can:list:write')
            ->name('auth.tokens.revoke');

        // Current user
        Route::get('/user', [ApiUserController::class, 'me'])->name('user.me');

        // Lists of titles (card 7045)
        Route::get('/anime', [ApiCatalogueController::class, 'index'])->name('anime.index');
        Route::get('/season', [ApiCatalogueController::class, 'season'])->name('season');
        Route::get('/schedule', [ApiCatalogueController::class, 'schedule'])->name('schedule');
        Route::get('/top/rated', [ApiCatalogueController::class, 'topRated'])->name('top.rated');
        Route::get('/top/popular', [ApiCatalogueController::class, 'topPopular'])->name('top.popular');

        Route::middleware('feature:studio-pages')->group(function () {
            Route::get('/studios', [ApiStudioController::class, 'index'])->name('studios.index');
            Route::get('/studios/{studio:slug}', [ApiStudioController::class, 'show'])->name('studios.show');
        });
        Route::middleware('feature:voice-actor-pages')->group(function () {
            Route::get('/people', [ApiPersonController::class, 'index'])->name('people.index');
            Route::get('/people/{person:slug}', [ApiPersonController::class, 'show'])->name('people.show');
        });

        // Anime lookup
        Route::get('/anime/search', ApiSearchController::class)->name('anime.search');
        Route::get('/anime/anilist/{anilistId}', [ApiAnimeController::class, 'showByAnilistId'])
            ->whereNumber('anilistId')
            ->name('anime.anilist');
        Route::get('/anime/{anime:slug}', [ApiAnimeController::class, 'show'])->name('anime.show');

        // Playlists (card 7057)
        Route::middleware(['feature:playlists', 'token.can'])->prefix('playlists')->name('playlists.')->group(function () {
            Route::get('/', [ApiPlaylistController::class, 'index'])->name('index');
            Route::post('/', [ApiPlaylistController::class, 'store'])->name('store');
            Route::get('/{playlist:slug}', [ApiPlaylistController::class, 'show'])->name('show');
            Route::patch('/{playlist:id}', [ApiPlaylistController::class, 'update'])->whereNumber('playlist')->name('update');
            Route::delete('/{playlist:id}', [PlaylistController::class, 'destroy'])->whereNumber('playlist')->name('destroy');
            Route::post('/{playlist:id}/items', [PlaylistController::class, 'addItem'])->whereNumber('playlist')->name('items.store');
            Route::patch('/{playlist:id}/items/{item}', [PlaylistController::class, 'updateItem'])->whereNumber(['playlist', 'item'])->name('items.update');
            Route::delete('/{playlist:id}/items/{item}', [PlaylistController::class, 'removeItem'])->whereNumber(['playlist', 'item'])->name('items.remove');
            Route::patch('/{playlist:id}/reorder', [PlaylistController::class, 'reorder'])->whereNumber('playlist')->name('reorder');
        });

        // List CRUD
        Route::middleware('token.can')->group(function () {
            Route::get('/list', [ApiListController::class, 'index'])->name('list.index');
            Route::get('/list/anime/{anime:id}', [ApiListController::class, 'showByAnime'])->name('list.show-anime');
            Route::post('/list', [ApiListController::class, 'store'])->name('list.store');
            Route::patch('/list/{entry}', [ApiListController::class, 'update'])->name('list.update');
            Route::delete('/list/{entry}', [ApiListController::class, 'destroy'])->name('list.destroy');
        });
    });
});

// Admin
Route::middleware(['auth', 'admin', 'admin.recorded'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/users', [AdminUserController::class, 'index'])->name('users');
    Route::get('/users/search', [AdminUserController::class, 'search'])->name('users.search');
    Route::patch('/users/{user}/toggle-admin', [AdminUserController::class, 'toggleAdmin'])
        ->middleware('password.recent')
        ->name('users.toggle-admin');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    Route::get('/anime', [AdminAnimeController::class, 'index'])->name('anime.index');
    Route::get('/anime/{anime:id}/edit', [AdminAnimeController::class, 'edit'])->name('anime.edit');
    Route::patch('/anime/{anime:id}', [AdminAnimeController::class, 'update'])->name('anime.update');
    Route::patch('/anime/{anime:id}/visibility', [AdminAnimeController::class, 'updateVisibility'])->name('anime.visibility');
    Route::patch('/anime/{anime:id}/nsfw', [AdminAnimeController::class, 'updateNsfw'])->name('anime.nsfw');
    Route::delete('/anime/{anime:id}/rewrite', [AdminAnimeController::class, 'reset'])->name('anime.reset');

    // Card 4479: blog posts.
    Route::get('/blog', [AdminBlogPostController::class, 'index'])->name('blog.index');
    Route::get('/blog/create', [AdminBlogPostController::class, 'create'])->name('blog.create');
    Route::post('/blog', [AdminBlogPostController::class, 'store'])->name('blog.store');
    Route::get('/blog/{post:id}/edit', [AdminBlogPostController::class, 'edit'])->name('blog.edit');
    Route::patch('/blog/{post:id}', [AdminBlogPostController::class, 'update'])->name('blog.update');
    Route::patch('/blog/{post:id}/publish', [AdminBlogPostController::class, 'publish'])->name('blog.publish');
    Route::delete('/blog/{post:id}', [AdminBlogPostController::class, 'destroy'])->name('blog.destroy');
    // Card 4480: image uploads from the editor and the cover image field.
    Route::post('/blog/images', [AdminBlogImageController::class, 'store'])->name('blog.images.store');

    Route::get('/features', [AdminFeatureFlagController::class, 'index'])->name('features');
    Route::patch('/features/{feature}', [AdminFeatureFlagController::class, 'update'])->name('features.update');
    Route::post('/features/{feature}/users', [AdminFeatureFlagController::class, 'activateForUser'])->name('features.activate-user');
    Route::delete('/features/{feature}/users/{user}', [AdminFeatureFlagController::class, 'deactivateForUser'])->name('features.deactivate-user');

    Route::get('/roles', [AdminRoleController::class, 'index'])->name('roles');
    Route::post('/roles/{role}/users', [AdminRoleController::class, 'assign'])->name('roles.assign');
    Route::delete('/roles/{role}/users/{user}', [AdminRoleController::class, 'remove'])->name('roles.remove');

    Route::get('/jobs', [AdminJobObservabilityController::class, 'index'])->name('jobs');
    Route::post('/jobs/anime', [AdminJobObservabilityController::class, 'enqueueAnime'])->name('jobs.enqueue-anime');
    Route::post('/jobs/sync/incremental', [AdminJobObservabilityController::class, 'enqueueIncrementalSync'])->name('jobs.sync.incremental');
    Route::post('/jobs/sync/stale-refresh', [AdminJobObservabilityController::class, 'enqueueStaleRefresh'])->name('jobs.sync.stale-refresh');
    Route::delete('/jobs/refresh-exclusions', [AdminJobObservabilityController::class, 'clearRefreshExclusions'])->name('jobs.refresh-exclusions.clear');
    Route::delete('/jobs/failed', [AdminJobObservabilityController::class, 'flushFailed'])->name('jobs.failed.flush');
    Route::get('/jobs/failed/{uuid}', [AdminJobObservabilityController::class, 'showFailed'])->name('jobs.failed.show');
    Route::post('/jobs/failed/{uuid}/retry', [AdminJobObservabilityController::class, 'retryFailed'])->name('jobs.failed.retry');
    Route::delete('/jobs/failed/{uuid}', [AdminJobObservabilityController::class, 'forgetFailed'])->name('jobs.failed.forget');
});

// Unknown URLs go through the web middleware too, so the 404 page knows who is
// signed in (session, shared props). Any method, so a POST to an unknown URL
// stays a 404 (not 405); it only aborts, so it needs no CSRF check. Laravel 13's
// web group runs PreventRequestForgery: excluding the deprecated ValidateCsrfToken
// subclass does nothing (a POST answered 419, card 4488).
Route::any('{fallbackPlaceholder}', fn () => abort(404))
    ->where('fallbackPlaceholder', '.*')
    ->fallback()
    ->withoutMiddleware(PreventRequestForgery::class);
