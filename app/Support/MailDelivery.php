<?php

namespace App\Support;

use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Whether this site can send email at all. A live site left on Laravel's `log` or `array`
 * mailer accepts every message and delivers none (card 6669). One whose mailer can't even be
 * built, such as `ses` without its package, sends nothing either (card 9109).
 */
class MailDelivery
{
    private const SILENT_TRANSPORTS = ['log', 'array'];

    public static function isSetUp(): bool
    {
        if (! app()->isProduction()) {
            return true;
        }

        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        if ($transport === null || in_array($transport, self::SILENT_TRANSPORTS, true)) {
            return false;
        }

        try {
            // Opens no connection.
            Mail::mailer();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
