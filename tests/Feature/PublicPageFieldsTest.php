<?php

namespace Tests\Feature;

use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\Genre;
use App\Services\SeasonService;
use App\Support\CardFields;
use Tests\TestCase;

/** Card 6406: the public pages get only the card fields they read. */
class PublicPageFieldsTest extends TestCase
{
    private function listable(array $attributes = []): Anime
    {
        $season = app(SeasonService::class)->currentSeason();
        $anime = Anime::factory()->create([
            'is_adult' => false,
            'format' => 'TV',
            'season' => $season['season'],
            'season_year' => $season['year'],
            'bayesian_score' => 80,
            'popularity' => 1000,
            'cover_image_large' => 'https://s4.anilist.co/large.jpg',
            'cover_image_medium' => 'https://s4.anilist.co/medium.jpg',
            ...$attributes,
        ]);
        $anime->genres()->attach(Genre::factory()->create()->id);
        AiringSchedule::create(['anime_id' => $anime->id, 'anilist_airing_id' => 7, 'episode' => 7, 'airs_at' => now()->addHour()]);

        return $anime;
    }

    private function assertFields(array $expected, array $card): void
    {
        $this->assertEqualsCanonicalizing($expected, array_keys($card));
    }

    public function test_each_page_gets_the_fields_it_reads(): void
    {
        $this->listable();
        $props = fn (string $url): array => $this->get($url)->assertOk()->viewData('page')['props'];

        // Twice: filled, then from the cache.
        foreach ([1, 2] as $visit) {
            $this->assertFields(CardFields::BROWSE, $props('/anime')['anime']['data'][0]);
            $this->assertFields(CardFields::RANKED, $props('/top')['anime'][0]);
            $this->assertFields(CardFields::RANKED, $props('/top/popular')['anime'][0]);

            $seasonal = $props('/seasonal')['groups'][0]['anime'][0];
            $this->assertFields(CardFields::GRID, $seasonal);
            $this->assertSame(['episode' => 7], $seasonal['next_airing_episode']);
        }
    }

    public function test_a_card_keeps_what_the_page_falls_back_to(): void
    {
        $card = [
            'id' => 1, 'slug' => null, 'anilist_id' => 99, 'title_romaji' => 'X', 'title_english' => null, 'format' => 'TV',
            'cover_image_large' => null, 'cover_image_medium' => 'medium.jpg', 'cover_image_color' => null, 'average_score' => null,
        ];
        $row = CardFields::card($card, CardFields::ROW);
        $this->assertSame('medium.jpg', $row['cover_image_medium']);
        $this->assertSame(99, $row['anilist_id']);

        $row = CardFields::card(['slug' => 'x', 'cover_image_large' => 'large.jpg'] + $card, CardFields::ROW);
        $this->assertArrayNotHasKey('cover_image_medium', $row);
        $this->assertArrayNotHasKey('anilist_id', $row);

        $row = CardFields::card(['average_score' => 7.1, 'bayesian_score' => null] + $card, CardFields::RANKED);
        $this->assertSame(7.1, $row['average_score']);
        $row = CardFields::card(['average_score' => 7.1, 'bayesian_score' => 7.4] + $card, CardFields::RANKED);
        $this->assertArrayNotHasKey('average_score', $row);
    }

    public function test_the_filter_options_have_their_own_address(): void
    {
        $anime = $this->listable();

        $this->assertArrayNotHasKey('genres', $this->get('/anime')->viewData('page')['props']);
        $response = $this->getJson('/api/anime/filters')->assertOk()
            ->assertJsonPath('genres.0.name', $anime->genres()->first()->name)
            ->assertJsonStructure(['genres', 'studios']);
        $this->assertStringContainsString('max-age=3600', (string) $response->headers->get('Cache-Control'));
    }
}
