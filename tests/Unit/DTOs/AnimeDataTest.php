<?php

namespace Tests\Unit\DTOs;

use App\DTOs\AiringScheduleData;
use App\DTOs\AnimeData;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Card 7127: what AniList sends is checked against our columns. */
class AnimeDataTest extends TestCase
{
    public function test_values_that_dont_fit_are_cut_or_left_out(): void
    {
        $anime = AnimeData::fromAniList([
            'id' => 1,
            'idMal' => -4,
            'title' => ['romaji' => str_repeat('あ', 300), 'english' => ['no' => 'text'], 'native' => null],
            'synonyms' => ['One', null, 3, 'Two'],
            'format' => 'A_FORMAT_LONGER_THAN_ITS_COLUMN',
            'status' => 'RELEASING',
            'season' => 'WINTER',
            'seasonYear' => 99999,
            'episodes' => 70000,
            'duration' => -1,
            'startDate' => ['year' => 2024, 'month' => 2, 'day' => 30],
            'endDate' => ['year' => 0, 'month' => 13, 'day' => 1],
            'description' => "Broken \xC3 text",
            'coverImage' => ['large' => 'https://img.example/'.str_repeat('a', 300), 'medium' => 'https://img.example/a.png'],
            'averageScore' => 101,
            'meanScore' => 80,
            'popularity' => 5_000_000_000,
            'updatedAt' => 99_999_999_999,
            'trailer' => ['id' => 12, 'site' => 'youtube'],
            'genres' => ['Action', null, ['x']],
        ]);

        $this->assertNull($anime->mal_id);
        $this->assertSame(str_repeat('あ', 255), $anime->title_romaji);
        $this->assertNull($anime->title_english);
        $this->assertSame(['One', 'Two'], $anime->title_synonyms);
        $this->assertNull($anime->format);
        $this->assertSame('WINTER', $anime->season);
        $this->assertNull($anime->season_year);
        $this->assertNull($anime->episodes);
        $this->assertTrue($anime->episode_count_unknown);
        $this->assertNull($anime->duration);
        $this->assertSame(['2024-02-01', 'month'], [$anime->aired_from->format('Y-m-d'), $anime->aired_from_precision]);
        $this->assertNull($anime->aired_to);
        $this->assertTrue(mb_check_encoding($anime->synopsis, 'UTF-8'));
        $this->assertNull($anime->cover_image_large);
        $this->assertSame('https://img.example/a.png', $anime->cover_image_medium);
        $this->assertSame([null, 80], [$anime->average_score, $anime->mean_score]);
        $this->assertNull($anime->popularity);
        $this->assertNull($anime->anilist_updated_at);
        $this->assertNull($anime->trailer_url);
        $this->assertCount(1, $anime->genres);
        $this->assertNull($anime->is_adult, 'Not said is not the same as not for adults.');
    }

    public function test_entries_that_cant_be_linked_are_left_out(): void
    {
        $anime = AnimeData::fromAniList([
            'id' => 1,
            'studios' => ['edges' => [
                ['isMain' => true, 'node' => ['id' => 5, 'name' => 'Real']],
                ['node' => ['id' => 6, 'name' => null]],
                ['node' => null],
                null,
            ]],
            'externalLinks' => [['site' => 'Netflix', 'url' => 'https://netflix.example'], ['site' => null, 'url' => 'https://x.example']],
            'relations' => ['edges' => [
                ['relationType' => 'SEQUEL', 'node' => ['id' => 2, 'type' => 'ANIME']],
                ['relationType' => null, 'node' => ['id' => 3, 'type' => 'ANIME']],
                ['relationType' => 'SEQUEL', 'node' => ['id' => null, 'type' => 'ANIME']],
            ]],
            'characters' => ['edges' => [
                ['role' => 'MAIN', 'node' => ['id' => 7, 'name' => ['full' => 'Hero']], 'voiceActorsJp' => [['id' => 8, 'name' => ['first' => 'A', 'last' => 'B']], ['name' => []]]],
                ['role' => 'MAIN', 'node' => ['name' => ['full' => 'Nobody']]],
            ]],
            'nextAiringEpisode' => ['id' => 9, 'episode' => 0, 'airingAt' => 1_800_000_000],
        ]);

        $this->assertSame(['Real'], array_map(fn ($edge) => $edge->studio->name, $anime->studios));
        $this->assertSame(['Netflix'], array_map(fn ($link) => $link->platform, $anime->external_links));
        $this->assertSame([2], array_map(fn ($relation) => $relation->related_anilist_id, $anime->relations));
        $this->assertCount(1, $anime->characters);
        $this->assertSame(['A  B'], array_map(fn ($actor) => $actor->person->name_full, $anime->characters[0]->voice_actors));
        $this->assertSame([], $anime->airing_schedules);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function withoutAnId(): array
    {
        return ['missing' => [[]], 'zero' => [['id' => 0]], 'not a number' => [['id' => 'abc']], 'a list' => [['id' => [1]]]];
    }

    /** @param  array<string, mixed>  $media */
    #[DataProvider('withoutAnId')]
    public function test_a_title_without_an_id_is_refused(array $media): void
    {
        $this->expectException(InvalidArgumentException::class);

        AnimeData::fromAniList($media);
    }

    public function test_an_airing_needs_an_id_a_time_and_a_possible_episode(): void
    {
        $good = ['id' => 1, 'episode' => 3, 'airingAt' => 1_800_000_000];

        $this->assertSame(3, AiringScheduleData::fromAniList($good)?->episode);
        $this->assertNull(AiringScheduleData::fromAniList([...$good, 'id' => null]));
        $this->assertNull(AiringScheduleData::fromAniList([...$good, 'episode' => 70000]));
        $this->assertNull(AiringScheduleData::fromAniList([...$good, 'airingAt' => 99_999_999_999]));
    }
}
