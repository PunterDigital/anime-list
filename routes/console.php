<?php

use App\Jobs\RecheckTitlesThatLeftStatus;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Targeted syncs: keep actively relevant data fresh. After each one, titles we still have in that
// status but AniList no longer lists there are asked for by id (RecheckTitlesThatLeftStatus).
Schedule::command('sync:anime --status=RELEASING')
    ->everySixHours()
    ->timezone('UTC')
    ->withoutOverlapping(120)
    ->onFailure(function () {
        Log::error('Scheduled RELEASING anime sync failed');
    });

Schedule::command('sync:anime --status=NOT_YET_RELEASED')
    ->dailyAt('04:00')
    ->timezone('UTC')
    ->withoutOverlapping(120)
    ->onFailure(function () {
        Log::error('Scheduled NOT_YET_RELEASED anime sync failed');
    });

// Titles on a break have no sync of their own, and few come back: ask for all of them by id, 50 per
// request, so one that ended is finished here the same day (card 8328).
Schedule::call(function (): void {
    RecheckTitlesThatLeftStatus::dispatch('HIATUS', now()->timestamp)->onQueue('sync');
})
    ->name('recheck-titles-on-a-break')
    ->dailyAt('04:20')
    ->timezone('UTC');

// Weekly incremental sync for everything else. It leaves FINISHED out (see the monthly job below), so
// it never sees that a title has just finished: the targeted syncs above take care of that.
Schedule::command('sync:anime')
    ->weeklyOn(1, '03:00')
    ->timezone('UTC')
    ->withoutOverlapping(120)
    ->onFailure(function () {
        Log::error('Scheduled incremental anime sync failed');
    });

// Monthly incremental sweep for FINISHED anime — most never change, so we only
// pick up the small number AniList edited in the past month.
Schedule::command('sync:anime --finished')
    ->monthlyOn(1, '02:00')
    ->timezone('UTC')
    ->withoutOverlapping(240)
    ->onFailure(function () {
        Log::error('Scheduled FINISHED incremental anime sync failed');
    });

// Chip away at the stale-data backlog nightly. Anime that have clearly
// settled (long finished, or gone from AniList) are flagged out of the sweep
// as they are refreshed, so the backlog shrinks instead of cycling.
Schedule::command('anime:refresh-stale')
    ->dailyAt('01:00')
    ->timezone('UTC')
    ->withoutOverlapping(360)
    ->onFailure(function () {
        Log::error('Scheduled stale anime refresh failed');
    });

// Two weeks, so "Next week" on /schedule is complete on every day of this one (card 6683).
Schedule::command('sync:schedule --days=14')
    ->hourly()
    ->withoutOverlapping(55)
    ->onFailure(function () {
        Log::error('Scheduled airing schedule sync failed');
    });

// Recalculate Bayesian scores twice daily (after syncs finish)
Schedule::command('anime:recalculate-bayesian')
    ->twiceDaily(5, 17)
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Bayesian score recalculation failed');
    });

// Card 6691: titles the normal syncs no longer touch. Once every title has its date precision, it
// finds nothing to do and can go.
Schedule::command('anime:fill-date-precision')
    ->hourlyAt(40)
    ->withoutOverlapping(55);

// Card 5717: the /people index sorts by this stored count.
Schedule::command('people:refresh-role-counts')
    ->hourlyAt(25)
    ->withoutOverlapping(30)
    ->onFailure(function () {
        Log::error('People role count refresh failed');
    });

// Card 6680: the words behind "Did you mean ...?".
Schedule::command('search:refresh-words')
    ->dailyAt('04:45')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Search word refresh failed');
    });

// Refresh top popular cache daily
Schedule::call(function () {
    Cache::forget('top:v2:popular:100');
})->dailyAt('05:15')->timezone('UTC');

// Nightly "Picked for you" precompute for active users
Schedule::command('recommendations:precompute')
    ->dailyAt('06:00')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Scheduled recommendations precompute failed');
    });

// Prune old raw API responses to keep the table from ballooning
Schedule::command('anilist:prune-raw-responses')
    ->dailyAt('05:00')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Scheduled raw_api_responses prune failed');
    });

// API tokens unused for half a year are refused already; this deletes them (card 5529).
Schedule::command('api-tokens:prune-unused')
    ->dailyAt('03:30')
    ->timezone('UTC')
    ->onFailure(function () {
        Log::error('Pruning unused API tokens failed');
    });

// Card 9041: after the pruning, and at a time of day for email.
Schedule::command('api-tokens:announce-ending')
    ->dailyAt('09:00')
    ->timezone('UTC')
    ->withoutOverlapping(60)
    ->onFailure(function () {
        Log::error('Announcing API tokens that end soon failed');
    });

// The audit trail is kept for 90 days (card 7113).
Schedule::command('audit:prune')
    ->dailyAt('03:32')
    ->timezone('UTC')
    ->onFailure(function () {
        Log::error('Pruning the audit trail failed');
    });

// Connections of AI apps that ended, and apps nobody connected (card 7046).
Schedule::command('mcp:prune')
    ->dailyAt('03:35')
    ->timezone('UTC')
    ->onFailure(function () {
        Log::error('Pruning connected apps failed');
    });

// Accounts closed 14 days ago go for good, by their owner (card 6697) or by an admin (card 6933).
// One that an admin deleted before card 6933 is never one of these. `accounts:erase-old-deleted`
// is for those, and it is only ever run by hand: don't schedule it.
Schedule::command('accounts:erase-closed')
    ->dailyAt('03:45')
    ->timezone('UTC')
    ->withoutOverlapping(60)
    ->onFailure(function () {
        Log::error('Erasing closed accounts failed');
    });
