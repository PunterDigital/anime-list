<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile
    |--------------------------------------------------------------------------
    |
    | Protects the contact form from bots when the visitor is not signed in.
    | The site key is public (it ships in the page markup); the secret key is
    | only ever used server-side to verify a token.
    |
    | Without both keys the form is closed for signed-out visitors. Cloudflare
    | publishes test key pairs for local development (.env.example has the one
    | that always passes); App\Services\TurnstileVerifier doesn't accept those
    | in production (cards 7134 and 7763).
    |
    */

    'site_key' => env('TURNSTILE_SITE_KEY', ''),

    'secret_key' => env('TURNSTILE_SECRET_KEY', ''),

    'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
];
