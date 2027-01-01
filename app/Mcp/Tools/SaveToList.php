<?php

namespace App\Mcp\Tools;

use App\Http\Middleware\UseMcpAccount;
use App\Mcp\AnimeData;
use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\UserListService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/** The saving itself is the site's (UserListService), so "completed" fills in the episodes here too. */
#[Name('save_to_list')]
#[Title('Add or update a title on your list')]
#[Description('Add an anime to the list of the person who is signed in, or change it when it is already there. Only what you send changes, and the old values are in "before" of the answer. Adding needs list_status. Someone who says they finished a title wants "completed", which fills in the episodes and the date.')]
#[IsDestructive]
#[IsIdempotent]
class SaveToList extends Tool
{
    public function __construct(
        private readonly UserListService $lists,
    ) {}

    /** A read-only connection (card 7145) doesn't have this tool: it isn't listed and can't be called. */
    public function shouldRegister(): bool
    {
        return request()->attributes->get(UseMcpAccount::CAN_CHANGE) === true;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'anime_id' => $schema->integer()->description('From search_anime or read_list.')->required(),
            'list_status' => $schema->string()->enum(UserAnimeList::STATUSES),
            'score' => $schema->integer()->min(0)->max(10)->description('1 to 10. 0 takes the score away.'),
            'episodes_watched' => $schema->integer()->min(0),
            'notes' => $schema->string()->max(UserAnimeList::MAX_NOTES_LENGTH)->description('Private notes. Replaces the ones that are there.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $request->validate(['anime_id' => ['required', 'integer']]);

        $anime = Anime::query()->safeForWork()->visible()->find((int) $request->get('anime_id'));

        if ($anime === null) {
            return Response::error('There is no anime with this anime_id. Look the title up with search_anime.');
        }

        /** @var User $user */
        $user = $request->user();
        $entry = $user->animeList()->where('anime_id', $anime->id)->first();

        $data = $request->validate([
            'list_status' => [$entry === null ? 'required' : 'sometimes', 'string', Rule::in(UserAnimeList::STATUSES)],
            'score' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'episodes_watched' => ['sometimes', 'integer', 'min:0', 'max:'.($anime->episodes ?: UserAnimeList::MAX_PROGRESS)],
            'notes' => ['sometimes', 'string', 'max:'.UserAnimeList::MAX_NOTES_LENGTH],
        ], [
            'list_status.required' => 'This title is not on the list yet. Send list_status to add it.',
        ]);

        $changes = array_filter([
            'status' => $data['list_status'] ?? null,
            'score' => $data['score'] ?? null,
            'progress' => $data['episodes_watched'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], fn ($value) => $value !== null);

        if ($changes === []) {
            return Response::error('Send what to change: list_status, score, episodes_watched or notes.');
        }

        // Nothing keeps the old values, so the app gets them back (card 7147).
        $before = $entry === null ? null : AnimeData::entry($entry->load('anime.genres'));

        $saved = $entry === null
            ? $this->lists->store($user, ['anime_id' => $anime->id, ...$changes])
            : $this->lists->update($entry, $changes);

        return Response::json([
            'saved' => $entry === null ? 'added' : 'updated',
            'entry' => AnimeData::entry($saved->load('anime.genres')),
            ...($before === null ? [] : ['before' => $before]),
        ]);
    }
}
