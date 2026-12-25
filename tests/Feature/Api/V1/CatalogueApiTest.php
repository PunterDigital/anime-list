<?php

namespace Tests\Feature\Api\V1;

use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterVoiceActor;
use App\Models\Genre;
use App\Models\Person;
use App\Models\Studio;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The catalogue in the public API (card 7045): the same titles as on the site's pages. */
class CatalogueApiTest extends TestCase
{
    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('scout.driver', 'null');
        $this->travelTo('2026-11-18 12:00:00');

        $this->user = User::factory()->create(['timezone' => 'UTC']);
        foreach (['public-api', 'studio-pages', 'voice-actor-pages', 'anitrack-rating'] as $flag) {
            Feature::for($this->user)->activate($flag);
        }
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    private function api(string $path): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$this->token}")->getJson("/api/v1{$path}");
    }

    /** @param  array<string, mixed>  $attributes */
    private function anime(string $title, array $attributes = []): Anime
    {
        return Anime::factory()->create([
            'title_romaji' => $title,
            'title_english' => null,
            'format' => 'TV',
            'status' => 'RELEASING',
            'season' => 'FALL',
            'season_year' => 2026,
            'popularity' => 100,
            'bayesian_score' => 80,
            'is_adult' => false,
            ...$attributes,
        ]);
    }

    /** One title that may be listed next to an adult, an NSFW and a hidden one. */
    private function listableAndNot(): array
    {
        return [
            $this->anime('Shown'),
            $this->anime('Adult', ['is_adult' => true]),
            $this->anime('Nsfw', ['nsfw_at' => now()]),
            $this->anime('Hidden', ['hidden_at' => now()]),
        ];
    }

    /** @return array<string, array{string}> */
    public static function titleLists(): array
    {
        return [
            'browse' => ['/anime'],
            'season' => ['/season'],
            'top rated' => ['/top/rated'],
            'most popular' => ['/top/popular'],
        ];
    }

    #[DataProvider('titleLists')]
    public function test_a_list_needs_a_token_and_leaves_out_what_the_site_leaves_out(string $path): void
    {
        $this->listableAndNot();

        $this->getJson("/api/v1{$path}")->assertUnauthorized();

        $this->api($path)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.title_romaji', 'Shown')
            ->assertJsonStructure(['data' => [['id', 'slug', 'genres', 'next_airing_episode']], 'total', 'meta' => ['current_page', 'last_page', 'per_page']]);
    }

    #[DataProvider('titleLists')]
    public function test_a_list_comes_in_pages_without_doubles(string $path): void
    {
        // All equally popular and equally good.
        foreach (range(1, 5) as $n) {
            $this->anime("Show {$n}");
        }

        $ids = [];
        foreach ([1, 2, 3] as $page) {
            $answer = $this->api("{$path}?per_page=2&page={$page}")->assertOk()
                ->assertJsonPath('total', 5)
                ->assertJsonPath('meta', ['current_page' => $page, 'last_page' => 3, 'per_page' => 2]);
            array_push($ids, ...array_column($answer->json('data'), 'id'));
        }
        $this->assertCount(5, array_unique($ids));

        // Past the end: empty, not a redirect.
        $this->api("{$path}?per_page=2&page=9")->assertOk()->assertJsonPath('data', [])->assertJsonPath('total', 5);
        $this->api("{$path}?per_page=101")->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->api("{$path}?page=0")->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_browse_takes_several_genres_formats_and_a_range_of_years(): void
    {
        $action = Genre::create(['name' => 'Action']);
        $drama = Genre::create(['name' => 'Drama']);

        $this->anime('Both')->genres()->attach([$action->id, $drama->id]);
        $this->anime('Movie', ['format' => 'MOVIE', 'popularity' => 50])->genres()->attach([$action->id, $drama->id]);
        $this->anime('Old', ['season_year' => 1999])->genres()->attach([$action->id, $drama->id]);
        $this->anime('Ova', ['format' => 'OVA'])->genres()->attach([$action->id, $drama->id]);
        $this->anime('One genre')->genres()->attach($action->id);

        $answer = $this->api('/anime?filter[genre]=Action,Drama&filter[format]=TV,MOVIE&filter[year_from]=2020&filter[year_to]=2026&sort=popularity')->assertOk();

        $this->assertSame(['Movie', 'Both'], array_column($answer->json('data'), 'title_romaji'));
    }

    public function test_an_unknown_filter_or_sort_is_refused_with_a_reason(): void
    {
        $this->assertStringContainsString('year_from', $this->api('/anime?filter[colour]=red')->assertBadRequest()->json('message'));
        $this->assertStringContainsString('average_score', $this->api('/anime?sort=colour')->assertBadRequest()->json('message'));
        $this->api('/anime?filter=red')->assertUnprocessable()->assertJsonValidationErrors('filter');
        $this->api('/anime?sort[]=popularity')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    public function test_the_season_is_the_current_one_unless_you_ask_for_another(): void
    {
        $this->anime('Now');
        $this->anime('Winter', ['season' => 'WINTER', 'season_year' => 2027]);

        $this->api('/season')->assertOk()
            ->assertJsonPath('season', 'FALL')->assertJsonPath('year', 2026)
            ->assertJsonPath('next', ['year' => 2027, 'season' => 'WINTER'])
            ->assertJsonPath('previous', ['year' => 2026, 'season' => 'SUMMER'])
            ->assertJsonPath('data.0.title_romaji', 'Now')->assertJsonPath('total', 1);

        $this->api('/season?year=2027&season=winter')->assertOk()
            ->assertJsonPath('data.0.title_romaji', 'Winter')->assertJsonPath('total', 1);

        $this->api('/season?season=autumn')->assertUnprocessable()->assertJsonValidationErrors('season');
        $this->api('/season?season[]=FALL')->assertUnprocessable()->assertJsonValidationErrors('season');
        $this->api('/season?year=1800')->assertUnprocessable()->assertJsonValidationErrors('year');
    }

    public function test_top_rated_leaves_out_titles_without_a_score_and_stops_at_100(): void
    {
        $this->anime('No score', ['bayesian_score' => null]);
        $this->anime('Best', ['bayesian_score' => 95]);
        Anime::factory()->count(105)->create(['bayesian_score' => 50, 'is_adult' => false]);

        $this->api('/top/rated')->assertOk()->assertJsonPath('total', 100)->assertJsonPath('data.0.title_romaji', 'Best');
        $this->api('/top/rated?per_page=30&page=4')->assertOk()->assertJsonCount(10, 'data');
    }

    public function test_the_schedule_is_a_week_in_the_time_zone_of_the_account(): void
    {
        $show = $this->anime('Weekly');
        // Monday Nov 16 in Tokyo starts on Sunday at 15:00 UTC.
        foreach (['2026-11-15 14:59:00' => 1, '2026-11-15 15:00:00' => 2, '2026-11-22 14:59:00' => 3, '2026-11-22 15:00:00' => 4] as $at => $episode) {
            $this->airing($show, $at, $episode);
        }
        $this->user->update(['timezone' => 'Asia/Tokyo']);

        $answer = $this->api('/schedule')->assertOk()
            ->assertJsonPath('timezone', 'Asia/Tokyo')
            ->assertJsonPath('from', '2026-11-15T15:00:00+00:00')
            ->assertJsonPath('until', '2026-11-22T15:00:00+00:00')
            ->assertJsonPath('data.0.anime.slug', $show->slug);
        $this->assertSame([2, 3], array_column($answer->json('data'), 'episode'));

        $this->assertSame([4], array_column($this->api('/schedule?week=1')->json('data'), 'episode'));
        $this->api('/schedule?week=2')->assertUnprocessable();
    }

    public function test_the_schedule_leaves_out_what_the_site_leaves_out_and_can_show_only_your_list(): void
    {
        [$shown, $adult, $nsfw, $hidden] = $this->listableAndNot();
        $other = $this->anime('Not on the list');
        foreach ([$shown, $adult, $nsfw, $hidden, $other] as $n => $anime) {
            $this->airing($anime, "2026-11-19 1{$n}:00:00", 1);
            if ($anime !== $other) {
                UserAnimeList::factory()->create(['user_id' => $this->user->id, 'anime_id' => $anime->id]);
            }
        }
        // Somebody else's list has nothing to do with it.
        UserAnimeList::factory()->create(['anime_id' => $other->id]);

        $slugs = fn (string $path) => array_column(array_column($this->api($path)->assertOk()->json('data'), 'anime'), 'slug');

        $this->assertSame([$shown->slug, $other->slug], $slugs('/schedule'));
        // An NSFW title you added yourself stays on yours, as on the site.
        $this->assertSame([$shown->slug, $nsfw->slug], $slugs('/schedule?my_list=1'));
        $this->assertSame([$shown->slug, $nsfw->slug], $slugs('/schedule?my_list=true'));
    }

    public function test_a_studio_comes_with_its_listable_titles(): void
    {
        $studio = Studio::factory()->create(['name' => 'Studio Bones']);
        Studio::factory()->create(['name' => 'Nothing to show'])->anime()->attach($this->anime('Gone', ['hidden_at' => now()]));
        $studio->anime()->attach(array_map(fn (Anime $a) => $a->id, $this->listableAndNot()));

        $this->api('/studios?search=bones')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.slug', 'studio-bones')
            ->assertJsonPath('data.0.anime_count', 1);
        $this->api('/studios')->assertOk()->assertJsonPath('total', 1);

        $this->api('/studios/studio-bones')->assertOk()
            ->assertJsonPath('studio.name', 'Studio Bones')
            ->assertJsonPath('studio.anime_count', 1)
            ->assertJsonPath('anime.total', 1)
            ->assertJsonPath('anime.data.0.title_romaji', 'Shown');

        $this->api('/studios/unknown')->assertNotFound();
    }

    public function test_a_voice_actor_comes_with_their_listable_roles(): void
    {
        $person = Person::factory()->create(['name_full' => 'Kana Hanazawa']);
        $person->forceFill(['role_count' => 1])->save();
        $character = Character::factory()->create(['name_full' => 'Nadeko']);
        foreach ($this->listableAndNot() as $anime) {
            CharacterVoiceActor::create(['anime_id' => $anime->id, 'character_id' => $character->id, 'person_id' => $person->id, 'language' => 'JAPANESE']);
        }

        $this->api('/people?search=hanazawa+kana')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.slug', 'kana-hanazawa')
            ->assertJsonPath('data.0.role_count', 1);

        $this->api('/people/kana-hanazawa')->assertOk()
            ->assertJsonPath('person.name_full', 'Kana Hanazawa')
            ->assertJsonPath('person.role_count', 1)
            ->assertJsonPath('roles.total', 1)
            ->assertJsonPath('roles.data.0.anime.title_romaji', 'Shown')
            ->assertJsonPath('roles.data.0.character.name_full', 'Nadeko')
            ->assertJsonPath('roles.data.0.language', 'JAPANESE');
    }

    public function test_studios_and_people_follow_the_flags_of_their_pages(): void
    {
        Feature::for($this->user)->deactivate('studio-pages');
        Feature::for($this->user)->deactivate('voice-actor-pages');

        $this->api('/studios')->assertNotFound();
        $this->api('/people')->assertNotFound();
        $this->api('/anime')->assertOk();
    }

    public function test_one_anime_has_its_next_episode_and_the_anitrack_rating(): void
    {
        $anime = $this->anime('Rated', ['anilist_id' => 4242]);
        $this->airing($anime, '2026-11-20 10:00:00', 7);
        UserAnimeList::factory()->count(9)->create(['anime_id' => $anime->id, 'score' => 8]);

        $this->api("/anime/{$anime->slug}")->assertOk()
            ->assertJsonPath('next_airing_episode.episode', 7)
            ->assertJsonPath('anitrack_rating', null);

        UserAnimeList::factory()->create(['anime_id' => $anime->id, 'score' => 10]);

        foreach (["/anime/{$anime->slug}", '/anime/anilist/4242'] as $path) {
            $this->api($path)->assertOk()->assertJsonPath('anitrack_rating', ['average' => 8.2, 'count' => 10]);
        }

        Feature::for($this->user)->deactivate('anitrack-rating');
        $this->api("/anime/{$anime->slug}")->assertOk()->assertJsonPath('anitrack_rating', null);
    }

    private function airing(Anime $anime, string $at, int $episode): void
    {
        AiringSchedule::create([
            'anilist_airing_id' => 1000 * $anime->id + $episode,
            'anime_id' => $anime->id,
            'episode' => $episode,
            'airs_at' => $at,
        ]);
    }
}
