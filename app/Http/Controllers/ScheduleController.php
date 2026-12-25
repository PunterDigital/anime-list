<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScheduleDayResource;
use App\Models\AiringSchedule;
use App\Models\UserAnimeList;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $week = max(0, min(1, (int) $request->query('week', 0)));
        $myListOnly = $request->boolean('my_list') && auth()->check();

        [$firstMonday, $lastMonday, $from, $until] = $this->window($request, $week);

        $query = AiringSchedule::query()
            ->with(['anime:id,slug,title_romaji,title_english,cover_image_medium,average_score'])
            ->where('airs_at', '>=', $from)
            ->where('airs_at', '<', $until)
            // Card 5719: the airing sync stores rows for every title in the
            // catalogue, adult ones included. Leave out adult, admin-NSFW and
            // hidden titles like the catalogue pages do; on "My list" an NSFW
            // title the viewer added themselves stays, as on their list.
            ->whereHas('anime', fn ($q) => $myListOnly
                ? $q->where('is_adult', false)->visible()
                : $q->safeForWork()->visible())
            ->orderBy('airs_at')
            ->orderBy('id');

        if ($myListOnly) {
            $listAnimeIds = UserAnimeList::where('user_id', auth()->id())
                ->pluck('anime_id');
            $query->whereIn('anime_id', $listAnimeIds);
        }

        return Inertia::render('SchedulePage', [
            'slots' => ScheduleDayResource::collection($query->get())->resolve($request),
            'weekOffset' => $week,
            'firstMonday' => $firstMonday,
            'lastMonday' => $lastMonday,
            'myListOnly' => $myListOnly,
            'isAuth' => auth()->check(),
        ]);
    }

    /**
     * The days are the viewer's own, so the page puts the shows under them (card 6663). An
     * account has a time zone, which gives one exact week. A guest's is only known in the
     * browser: they get every hour that is in the week anywhere, from UTC+14 to UTC-12. Around
     * Sunday night that is two possible weeks, and the page picks theirs.
     *
     * @return array{string, string, Carbon, Carbon} the first and last possible Monday, and the hours to send
     */
    private function window(Request $request, int $week): array
    {
        $monday = fn (Carbon $local): string => $local->copy()
            ->startOfWeek(Carbon::MONDAY)
            ->addWeeks($week)
            ->toDateString();

        $zone = $request->user()?->timezone;

        if ($zone !== null) {
            $date = $monday(now()->setTimezone($zone));
            $start = Carbon::parse($date, $zone);

            return [$date, $date, $start->copy()->utc(), $start->copy()->addWeek()->utc()];
        }

        $first = $monday(now()->subHours(12));
        $last = $monday(now()->addHours(14));

        return [
            $first,
            $last,
            Carbon::parse($first, 'UTC')->subHours(14),
            Carbon::parse($last, 'UTC')->addWeek()->addHours(12),
        ];
    }
}
