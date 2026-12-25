<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Person;
use App\Models\Studio;
use App\Services\FeatureFlagService;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Cards 6680, 6681 and 6693. */
class SearchSuggestionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        foreach ([
            ['Sousou no Frieren', "Frieren: Beyond Journey's End", 900],
            ['Kimetsu no Yaiba', 'Demon Slayer: Kimetsu no Yaiba', 950],
            ['Hagane no Renkinjutsushi: FULLMETAL ALCHEMIST', 'Fullmetal Alchemist: Brotherhood', 800],
            ['Shingeki no Kyojin', 'Attack on Titan', 990],
            ['Natsume Yuujinchou', "Natsume's Book of Friends", 999],
            ['NARUTO', 'Naruto', 700],
        ] as [$romaji, $english, $popularity]) {
            Anime::factory()->create([
                'title_romaji' => $romaji, 'title_english' => $english, 'title_native' => null, 'title_synonyms' => [],
                'popularity' => $popularity, 'is_adult' => false,
            ]);
        }
    }

    /** @return array<string, array{string, string, string}> */
    public static function typos(): array
    {
        return [
            'a letter missing' => ['Friern', 'frieren', "Frieren: Beyond Journey's End"],
            'a letter missing, two words' => ['Demon Slyer', 'demon slayer', 'Demon Slayer: Kimetsu no Yaiba'],
            'an l missing' => ['Fulmetal Alchemist', 'fullmetal alchemist', 'Fullmetal Alchemist: Brotherhood'],
            'romaji' => ['Shingeki no Kyojn', 'shingeki no kyojin', 'Attack on Titan'],
            'two letters swapped' => ['Naurto', 'naruto', 'Naruto'],
            'two mistakes' => ['fulmetl', 'fullmetal', 'Fullmetal Alchemist: Brotherhood'],
            'a wrong small word' => ['attack of titan', 'attack titan', 'Attack on Titan'],
        ];
    }

    #[DataProvider('typos')]
    public function test_a_typo_leads_to_the_title(string $typed, string $suggestion, string $title): void
    {
        $this->getJson('/api/search?q='.urlencode($typed))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('suggestion', $suggestion)
            ->assertJsonPath('close.0.title_english', $title);

        $this->get('/anime?filter[search]='.urlencode($typed))
            ->assertInertia(fn (Assert $page) => $page->where('suggestion', $suggestion)->where('anime.meta.total', 0));
        // The suggestion finds it.
        $this->get('/anime?filter[search]='.urlencode($suggestion))
            ->assertInertia(fn (Assert $page) => $page->where('suggestion', null)->where('anime.data.0.title_english', $title));
    }

    public function test_nonsense_and_hidden_titles_are_not_suggested(): void
    {
        $this->getJson('/api/search?q=qqwwzzxx')->assertOk()->assertJsonPath('suggestion', null)->assertJsonPath('close', []);

        Anime::query()->where('title_romaji', 'NARUTO')->update(['hidden_at' => now()]);
        $this->getJson('/api/search?q=narutp')->assertOk()->assertJsonPath('suggestion', null)->assertJsonPath('close', []);
    }

    public function test_a_title_hidden_after_the_answer_was_cached_leaves_the_suggestions(): void
    {
        $this->getJson('/api/search?q=narutp')->assertJsonCount(1, 'close');
        Anime::query()->where('title_romaji', 'NARUTO')->update(['hidden_at' => now()]);
        $this->getJson('/api/search?q=narutp')->assertJsonCount(0, 'close')->assertJsonPath('suggestion', null);
    }

    public function test_filters_that_hide_a_good_search_get_no_suggestion(): void
    {
        $this->get('/anime?filter[search]=frieren&filter[season_year]=1950')
            ->assertInertia(fn (Assert $page) => $page->where('suggestion', null)->where('anime.meta.total', 0));
    }

    public function test_the_total_is_what_browse_finds(): void
    {
        Anime::factory()->count(25)->sequence(fn ($s) => ['title_english' => "Monster {$s->index}"])->create(['is_adult' => false]);

        $this->getJson('/api/search?q=monster')->assertJsonPath('total', 25)->assertJsonCount(20, 'data');
        $this->get('/anime?filter[search]=monster')->assertInertia(fn (Assert $page) => $page->where('anime.meta.total', 25));

        Anime::query()->where('title_english', 'Monster 3')->update(['hidden_at' => now()]);
        $total = $this->getJson('/api/search?q=monster')->json('total');
        $this->assertContains($total, [24, 25]);
    }

    public function test_studios_and_people_are_found_when_their_pages_are_on(): void
    {
        $studio = Studio::factory()->create(['name' => 'Kyoto Animation', 'is_animation_studio' => true]);
        Anime::query()->first()->studios()->attach($studio);
        Studio::factory()->create(['name' => 'Kyoto Nothing', 'is_animation_studio' => true]);
        $person = Person::factory()->create(['name_full' => 'Kana Hanazawa']);
        $person->forceFill(['role_count' => 3])->save();

        $this->getJson('/api/search?q=kyoto+animation')->assertJsonPath('studios', []);
        app(FeatureFlagService::class)->setGlobalStatus('studio-pages', 'everyone');
        app(FeatureFlagService::class)->setGlobalStatus('voice-actor-pages', 'everyone');

        $this->getJson('/api/search?q=kyoto+animation')->assertJsonPath('studios', [['name' => 'Kyoto Animation', 'url' => "/studios/{$studio->slug}"]]);
        $this->getJson('/api/search?q=kyoto')->assertJsonCount(1, 'studios');
        $this->getJson('/api/search?q=hanazawa+kana')->assertJsonPath('people.0.name', 'Kana Hanazawa');
        foreach (['Hanazawa Kana', 'Kana Hanazawa', 'hanazawa, kana'] as $name) {
            $this->get('/people?search='.urlencode($name))->assertInertia(fn (Assert $page) => $page->where('people.meta.total', 1));
        }
        $this->get('/people?search=Kana+Nobody')->assertInertia(fn (Assert $page) => $page->where('people.meta.total', 0));
    }

    public function test_newest_has_started_airing_and_upcoming_has_not(): void
    {
        Anime::query()->update(['aired_from' => null]);
        foreach (['Old' => '-2 years', 'Today' => 'today', 'Next week' => '+7 days', 'Far' => '+3 years'] as $title => $when) {
            Anime::factory()->create(['title_english' => $title, 'aired_from' => now()->modify($when)->toDateString(), 'is_adult' => false]);
        }
        $titles = fn (string $query) => array_column($this->get("/anime?{$query}")->inertiaProps('anime.data'), 'title_english');

        $this->assertSame(['Today', 'Old'], $titles('sort=-aired_from'));
        $this->assertSame(['Next week', 'Far'], $titles('sort=upcoming'));
        Anime::query()->where('title_english', 'Far')->update(['status' => 'NOT_YET_RELEASED']);
        $this->assertContains('Far', $titles('sort=-aired_from&filter[status]=NOT_YET_RELEASED'));
    }

    public function test_a_page_past_the_end_goes_to_the_last_page_with_its_filters(): void
    {
        Anime::factory()->count(30)->create(['is_adult' => false, 'format' => 'OVA']);

        $location = $this->get('/anime?filter[format]=OVA&page=99999')->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('page=2', $location);
        $this->assertStringContainsString('OVA', $location);
        $this->get($location)->assertOk();
        $this->get('/anime?filter[search]=qqwwzzxx&page=5')->assertRedirect();

        app(FeatureFlagService::class)->setGlobalStatus('studio-pages', 'everyone');
        app(FeatureFlagService::class)->setGlobalStatus('voice-actor-pages', 'everyone');
        foreach (['/people', '/studios', '/producers'] as $path) {
            $this->get("{$path}?page=9")->assertRedirect();
            $this->get("{$path}?page=1")->assertOk();
        }
    }
}
