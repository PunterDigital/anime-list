<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * A limit that runs before the bearer token is checked (card 7157): Laravel puts its own one after
 * that, so a request with a wrong token never counts there. The order is in bootstrap/app.php.
 */
class ThrottleFailedSignIns extends ThrottleRequests {}
