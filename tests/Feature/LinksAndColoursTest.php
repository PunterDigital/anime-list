<?php

namespace Tests\Feature;

use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\ExternalId;
use App\Models\Person;
use App\Models\Studio;
use App\Support\AniListValue;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Card 7156: links from AniList are http(s) and colours are #rrggbb, when stored and when shown. */
class LinksAndColoursTest extends TestCase
{
    #[DataProvider('addresses')]
    public function test_only_web_addresses_count(mixed $value, bool $good): void
    {
        $this->assertSame($good ? $value : null, AniListValue::url($value));
    }

    /** @return array<string, array{mixed, bool}> */
    public static function addresses(): array
    {
        return [
            'https' => ['https://example.com/a?b=c', true],
            'http' => ['http://example.com', true],
            'capitals' => ['HTTPS://example.com', true],
            'script' => ['javascript:alert(1)', false],
            'script with an address in it' => ['javascript:alert(1)//https://example.com', false],
            'script on the second line' => ["https:\njavascript:alert(1)", false],
            'data' => ['data:text/html,hi', false],
            'no scheme' => ['//example.com', false],
            'space in front' => [' https://example.com', false],
            'empty' => ['', false],
            'a list' => [['https://example.com'], false],
        ];
    }

    #[DataProvider('colours')]
    public function test_only_hex_colours_count(mixed $value, bool $good): void
    {
        $this->assertSame($good ? $value : null, AniListValue::color($value));
    }

    /** @return array<string, array{mixed, bool}> */
    public static function colours(): array
    {
        return [
            'small letters' => ['#e4a15d', true],
            'capitals' => ['#E4A15D', true],
            'short' => ['#fff', false],
            'a name' => ['red', false],
            'not hex' => ['#gggggg', false],
            'something after it' => ['#e4a15d;', false],
            'a line break after it' => ["#e4a15d\n", false],
            'a number' => [123456, false],
        ];
    }

    public function test_what_the_sync_reads_is_checked(): void
    {
        $bad = 'javascript:alert(1)';
        $data = AnimeData::fromAniList([
            'id' => 1,
            'coverImage' => ['color' => 'red;x:y', 'large' => $bad],
            'externalLinks' => [['site' => 'Odd', 'url' => $bad], ['site' => 'Fine', 'url' => 'https://example.com']],
            'studios' => ['edges' => [['isMain' => true, 'node' => ['id' => 5, 'name' => 'Studio', 'siteUrl' => $bad]]]],
            'characters' => ['edges' => [[
                'role' => 'MAIN',
                'node' => ['id' => 7, 'name' => ['full' => 'Hero'], 'siteUrl' => $bad],
                'voiceActorsJp' => [['id' => 8, 'name' => ['first' => 'A', 'last' => 'B'], 'siteUrl' => $bad]],
            ]]],
        ]);

        $this->assertNull($data->cover_image_color);
        $this->assertNull($data->cover_image_large);
        $this->assertSame([null, 'https://example.com'], array_column($data->external_links, 'url'));
        $this->assertNull($data->studios[0]->studio->website_url);
        $this->assertNull($data->characters[0]->character->site_url);
        $this->assertNull($data->characters[0]->voice_actors[0]->person->site_url);
    }

    public function test_odd_values_that_are_stored_are_not_shown(): void
    {
        $anime = $this->withOddValues();

        $this->get(route('anime.show', $anime->slug))->assertOk()
            ->assertDontSee('javascript:alert', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('anime.cover_image_color', null)
                ->where('anime.trailer_url', null)
                ->where('anime.external_ids.1.url', null)
                ->where('anime.external_ids.0.url', 'https://example.com/show'));

        foreach ([Studio::class => 'website_url', Person::class => 'site_url', Character::class => 'site_url', Episode::class => 'site_url'] as $model => $column) {
            $this->assertNull($model::sole()->{$column}, $model);
            $this->assertNull($model::sole()->toArray()[$column], $model);
        }
    }

    public function test_the_migration_clears_odd_values_and_leaves_the_rest(): void
    {
        $odd = $this->withOddValues();
        $fine = Anime::factory()->create(['cover_image_color' => '#E4a15d', 'trailer_url' => 'https://www.youtube.com/watch?v=abc']);
        $none = Anime::factory()->create(['cover_image_color' => null]);
        $updated = DB::table('anime')->pluck('updated_at', 'id');

        (require database_path('migrations/2027_01_01_000002_clear_odd_links_and_colours.php'))->up();

        $stored = DB::table('anime')->get()->keyBy('id');
        $this->assertSame([null, null], [$stored[$odd->id]->cover_image_color, $stored[$odd->id]->trailer_url]);
        $this->assertSame(['#E4a15d', 'https://www.youtube.com/watch?v=abc'], [$stored[$fine->id]->cover_image_color, $stored[$fine->id]->trailer_url]);
        $this->assertNull($stored[$none->id]->cover_image_color);
        $this->assertEquals($updated, $stored->pluck('updated_at', 'id'));
        $this->assertSame([null, 'https://example.com/show'], DB::table('external_ids')->orderBy('id')->pluck('url')->all());
        $this->assertSame([null, null, null, null], [
            DB::table('studios')->value('website_url'), DB::table('people')->value('site_url'),
            DB::table('characters')->value('site_url'), DB::table('episodes')->value('site_url'),
        ]);
    }

    private function withOddValues(): Anime
    {
        $bad = 'javascript:alert(1)';
        $anime = Anime::factory()->create();
        ExternalId::create(['anime_id' => $anime->id, 'platform' => 'Odd', 'external_id' => '1']);
        ExternalId::create(['anime_id' => $anime->id, 'platform' => 'Fine', 'external_id' => '2', 'url' => 'https://example.com/show']);
        Studio::factory()->create();
        Person::factory()->create();
        Character::factory()->create();
        Episode::create(['anime_id' => $anime->id, 'number' => 1]);

        // Past the models, which would refuse them.
        DB::table('anime')->where('id', $anime->id)->update(['cover_image_color' => 'red;x:y', 'trailer_url' => $bad]);
        DB::table('external_ids')->where('platform', 'Odd')->update(['url' => $bad]);
        DB::table('studios')->update(['website_url' => $bad]);
        foreach (['people', 'characters', 'episodes'] as $table) {
            DB::table($table)->update(['site_url' => $bad]);
        }

        return $anime;
    }
}
