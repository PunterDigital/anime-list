<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksListEntry;
use App\Models\Anime;
use App\Models\UserAnimeList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListEntryRequest extends FormRequest
{
    use ChecksListEntry;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'anime_id' => [
                'required',
                'integer',
                Anime::existsOnSite(),
                Rule::unique('user_anime_lists')
                    ->where('user_id', $this->user()->id)
                    ->whereNull('deleted_at'),
            ],
            'status' => ['required', 'string', Rule::in(UserAnimeList::STATUSES)],
            'score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'progress' => $this->progressRules(),
            'started_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_private' => ['boolean'],
        ];
    }

    protected function totalEpisodes(): ?int
    {
        $id = $this->input('anime_id');

        return is_numeric($id) ? (Anime::whereKey((int) $id)->value('episodes') ?: null) : null;
    }

    protected function storedEntry(): ?UserAnimeList
    {
        return null;
    }
}
