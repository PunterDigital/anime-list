<?php

namespace App\Mcp\Tools;

use App\Mcp\AnimeData;
use App\Models\Anime;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_anime')]
#[Title('Search anime')]
#[Description('Find anime on AniTrack by title (English or Japanese in Latin letters). Gives the anime_id that save_to_list needs, best known titles first.')]
#[IsReadOnly]
class SearchAnime extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->min(2)->max(200)->description('Part of the title.')->required(),
            'limit' => $schema->integer()->min(1)->max(25)->description('How many titles at most. 10 when left out.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $found = Anime::query()
            ->safeForWork()->visible()
            ->searchTitle($data['query'])
            ->orderByDesc('popularity')
            ->orderByDesc('id')
            ->with('genres')
            ->limit($data['limit'] ?? 10)
            ->get();

        return Response::json(['results' => $found->map(AnimeData::title(...))->all()]);
    }
}
