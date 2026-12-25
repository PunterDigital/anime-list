<?php

namespace App\Http\Controllers;

use App\Services\SiteStatsService;
use Inertia\Inertia;
use Inertia\Response;

/** Card 7037: /stats, behind the `site-stats` flag. */
class SiteStatsController extends Controller
{
    public function __invoke(SiteStatsService $stats): Response
    {
        return Inertia::render('SiteStatsPage', $stats->get());
    }
}
