<?php

namespace App\Http\Requests\Concerns;

use App\Models\UserAnimeList;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * What adding and editing a list entry have in common (card 6677): the
 * episode limit, the order of the dates and the messages people read.
 */
trait ChecksListEntry
{
    abstract protected function totalEpisodes(): ?int;

    abstract protected function storedEntry(): ?UserAnimeList;

    /** An empty box means no episodes. */
    protected function prepareForValidation(): void
    {
        if ($this->has('progress') && $this->input('progress') === null) {
            $this->merge(['progress' => 0]);
        }
    }

    /** @return list<string> */
    protected function progressRules(): array
    {
        return ['integer', 'min:0', 'max:'.($this->totalEpisodes() ?? UserAnimeList::MAX_PROGRESS)];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['started_at', 'completed_at']) || ! $this->hasAny(['started_at', 'completed_at'])) {
                return;
            }

            $started = $this->has('started_at') ? $this->input('started_at') : $this->storedEntry()?->started_at;
            $completed = $this->has('completed_at') ? $this->input('completed_at') : $this->storedEntry()?->completed_at;

            if ($started && $completed && Carbon::parse($completed)->startOfDay()->lt(Carbon::parse($started)->startOfDay())) {
                $validator->errors()->add('completed_at', "The finish date can't be before the start date.");
            }
        }];
    }

    public function messages(): array
    {
        $total = $this->totalEpisodes();

        return [
            'progress.integer' => 'Enter a whole number of episodes.',
            'progress.min' => "Episodes can't be less than 0.",
            'progress.max' => $total === null
                ? 'Enter '.UserAnimeList::MAX_PROGRESS.' episodes or fewer.'
                : 'This anime has '.$total.' '.($total === 1 ? 'episode' : 'episodes').'.',
        ];
    }
}
