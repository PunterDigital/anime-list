<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

/** For seeders that make accounts to sign in with (card 7167). */
trait RefusesLiveSites
{
    protected function refuseLiveSites(): void
    {
        if (! app()->environment('local', 'testing', 'e2e')) {
            throw new RuntimeException(class_basename($this).' makes test accounts, so it only runs while APP_ENV is local, testing or e2e.');
        }
    }
}
