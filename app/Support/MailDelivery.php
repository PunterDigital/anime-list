<?php

namespace App\Support;

/**
 * Whether this site can send email at all. A live site left on Laravel's `log` or `array`
 * mailer accepts every message and delivers none (card 6669).
 */
class MailDelivery
{
    private const SILENT_TRANSPORTS = ['log', 'array'];

    public static function isSetUp(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return ! app()->isProduction() || ($transport !== null && ! in_array($transport, self::SILENT_TRANSPORTS, true));
    }
}
