<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksListEntry;
use App\Models\UserAnimeList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateListEntryRequest extends FormRequest
{
    use ChecksListEntry;

    public function authorize(): bool
    {
        $entry = $this->route('entry');

        return $entry instanceof UserAnimeList
            && $this->user()?->id === $entry->user_id;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(UserAnimeList::STATUSES)],
            'score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'progress' => $this->progressRules(),
            'started_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_private' => ['boolean'],
            'is_rewatching' => ['boolean'],
            // The most the column holds (card 7112).
            'rewatch_count' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    protected function totalEpisodes(): ?int
    {
        return $this->storedEntry()?->anime?->episodes ?: null;
    }

    protected function storedEntry(): ?UserAnimeList
    {
        $entry = $this->route('entry');

        return $entry instanceof UserAnimeList ? $entry : null;
    }
}
