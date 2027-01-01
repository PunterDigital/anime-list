<?php

namespace App\Mcp\Tools;

use App\Mcp\AnimeData;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('read_list')]
#[Title('Read your list')]
#[Description('Read the anime list of the person who is signed in, last changed first, 50 titles a page. Filter for questions like "what on my list is short and finished airing?".')]
#[IsReadOnly]
class ReadList extends Tool
{
    public const PER_PAGE = 50;

    private const AIRING = ['FINISHED', 'RELEASING', 'NOT_YET_RELEASED', 'CANCELLED', 'HIATUS'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'list_status' => $schema->string()->enum(UserAnimeList::STATUSES)->description('Only titles with this status.'),
            'title' => $schema->string()->max(200)->description('Only titles with these words in them.'),
            'airing_status' => $schema->string()->enum(self::AIRING)->description('Only titles that finished airing, are airing now, and so on.'),
            'max_episodes' => $schema->integer()->min(1)->description('Only titles with this many episodes or fewer. Titles whose length is unknown are left out.'),
            'page' => $schema->integer()->min(1)->description('1 when left out.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'list_status' => ['nullable', 'string', Rule::in(UserAnimeList::STATUSES)],
            'title' => ['nullable', 'string', 'max:200'],
            'airing_status' => ['nullable', 'string', Rule::in(self::AIRING)],
            'max_episodes' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $page = $user->animeList()
            ->when($data['list_status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->whereHas('anime', fn ($q) => $q
                ->safeForWork()->visible()
                ->when($data['title'] ?? null, fn ($anime, $title) => $anime->searchTitle($title))
                ->when($data['airing_status'] ?? null, fn ($anime, $status) => $anime->where('status', $status))
                ->when($data['max_episodes'] ?? null, fn ($anime, $max) => $anime->where('episodes', '<=', $max)))
            ->with(['anime' => fn ($q) => $q->select(AnimeData::COLUMNS), 'anime.genres'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, page: (int) ($data['page'] ?? 1));

        return Response::json([
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'entries' => collect($page->items())->map(AnimeData::entry(...))->all(),
        ]);
    }
}
