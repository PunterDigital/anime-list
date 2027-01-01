<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScheduleDayResource;
use App\Services\ScheduleService;
use App\Support\QueryText;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedule) {}

    public function __invoke(Request $request): Response
    {
        $week = max(0, min(1, (int) QueryText::from($request, 'week', '0')));
        $myListOnly = $request->boolean('my_list') && auth()->check();

        [$firstMonday, $lastMonday, $from, $until] = $this->window($request, $week);

        $slots = $this->schedule->between($from, $until, $myListOnly ? $request->user() : null)->get();

        return Inertia::render('SchedulePage', [
            'slots' => ScheduleDayResource::collection($slots)->resolve($request),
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
            $own = $this->schedule->week($zone, $week);

            return [$own['monday'], $own['monday'], $own['from'], $own['until']];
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
