<?php

namespace App\Services;

use App\Models\AiringSchedule;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The airings of a week, for /schedule and the public API (card 7045).
 */
class ScheduleService
{
    /**
     * A calendar week, Monday to Monday, in one time zone.
     *
     * @param  int  $offset  0 for this week, 1 for the next
     * @return array{monday: string, from: Carbon, until: Carbon} the hours in UTC
     */
    public function week(string $zone, int $offset): array
    {
        $monday = now()->setTimezone($zone)->startOfWeek(Carbon::MONDAY)->addWeeks($offset)->toDateString();
        $start = Carbon::parse($monday, $zone);

        return [
            'monday' => $monday,
            'from' => $start->copy()->utc(),
            'until' => $start->copy()->addWeek()->utc(),
        ];
    }

    /**
     * @param  User|null  $listOf  only the titles on this person's list
     * @return Builder<AiringSchedule>
     */
    public function between(Carbon $from, Carbon $until, ?User $listOf = null): Builder
    {
        return AiringSchedule::query()
            ->with(['anime:id,slug,title_romaji,title_english,cover_image_medium,average_score'])
            ->where('airs_at', '>=', $from)
            ->where('airs_at', '<', $until)
            // Card 5719: the airing sync stores rows for every title in the
            // catalogue, adult ones included. Leave out adult, admin-NSFW and
            // hidden titles like the catalogue pages do; on "My list" an NSFW
            // title the viewer added themselves stays, as on their list.
            ->whereHas('anime', fn ($q) => $listOf
                ? $q->where('is_adult', false)->visible()
                : $q->safeForWork()->visible())
            ->when($listOf, fn ($q, User $user) => $q->whereIn(
                'anime_id',
                UserAnimeList::where('user_id', $user->id)->pluck('anime_id'),
            ))
            ->orderBy('airs_at')
            ->orderBy('id');
    }
}
