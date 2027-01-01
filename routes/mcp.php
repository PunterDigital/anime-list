<?php

use App\Http\Middleware\AskBeforeConnecting;
use App\Http\Middleware\NarrowAppAccess;
use App\Http\Middleware\UseMcpAccount;
use App\Mcp\AniTrackServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

/*
 * AniTrack for AI apps (card 7046): the MCP server and signing in to it with OAuth. Not in the web
 * group: apps send no cookies. Only the page where a person approves an app is.
 *
 * Passport's own routes are off (AppServiceProvider), so nothing but these exists.
 */
Route::middleware('throttle:mcp-sign-in')->group(function () {
    // /.well-known/oauth-*, and /oauth/register.
    Mcp::oauthRoutes();

    Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])->name('passport.token');
});

Route::middleware(['web', AskBeforeConnecting::class])->group(function () {
    // Guests are sent to the login page by the controller, and come back here.
    Route::get('/oauth/authorize', [AuthorizationController::class, 'authorize'])->middleware('verified')->name('passport.authorizations.authorize');

    Route::middleware('auth')->group(function () {
        Route::post('/oauth/authorize', [ApproveAuthorizationController::class, 'approve'])->middleware(['verified', NarrowAppAccess::class])->name('passport.authorizations.approve');
        Route::delete('/oauth/authorize', [DenyAuthorizationController::class, 'deny'])->name('passport.authorizations.deny');
    });
});

Mcp::web('/mcp', AniTrackServer::class)
    ->middleware(['throttle.failed:failed-mcp', 'auth:mcp', UseMcpAccount::class, 'throttle:mcp'])
    ->name('mcp');
