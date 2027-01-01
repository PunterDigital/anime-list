<?php

namespace App\Mcp;

use App\Mcp\Tools\ReadList;
use App\Mcp\Tools\SaveToList;
use App\Mcp\Tools\SearchAnime;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/** Card 7046. On purpose there is no tool that deletes anything. */
#[Name('AniTrack')]
#[Version('1.0.0')]
#[Instructions('AniTrack keeps track of the anime someone watches. Look a title up with search_anime to get its anime_id, read their list with read_list, and add or change a title with save_to_list. Scores go from 1 to 10. Without save_to_list the person connected you as read-only. Nothing can be removed from the list here: people do that on the site.')]
class AniTrackServer extends Server
{
    protected array $tools = [
        SearchAnime::class,
        ReadList::class,
        SaveToList::class,
    ];
}
