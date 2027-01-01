<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Google's tag and the ads loader stay off pages with passwords, tokens or other people's
 * details (card 7164). A script that is in a page stays there during Inertia visits, so going
 * from one kind of page to the other is a full page load (OwnDocument).
 */
class OutsideScripts
{
    /** app.ts sends it when its page may have them. */
    public const HEADER = 'X-Outside-Scripts';

    private const NEVER_ON = [
        'Admin/*',
        'ConnectAppPage',
        'ConfirmEmailPage',
        'ConnectExtensionPage',
        'ForgotPasswordPage',
        'LoginPage',
        'RegisterPage',
        'ResetPasswordPage',
        'RestoreAccountPage',
        'SettingsPage',
    ];

    public static function allowedOn(string $component): bool
    {
        return ! Str::is(self::NEVER_ON, $component);
    }

    /** Is there anything to keep out? */
    public static function inUse(): bool
    {
        return config('analytics.ga_id') || config('analytics.ads_id') || (config('adsense.client') && config('adsense.slot'));
    }

    public static function inDocumentOf(Request $request): bool
    {
        return $request->headers->has(self::HEADER);
    }
}
