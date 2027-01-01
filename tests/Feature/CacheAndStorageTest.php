<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Genre;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\Recommendations\TasteProfileService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

/** Card 7163. */
class CacheAndStorageTest extends TestCase
{
    public function test_the_private_disk_has_no_web_address(): void
    {
        $this->assertSame([], array_filter(array_keys(Route::getRoutes()->getRoutesByName()), fn (string $name) => str_starts_with($name, 'storage.')));
    }

    public function test_the_api_never_signs_in_by_session(): void
    {
        $this->assertSame([], config('sanctum.guard'), '/api/v1 skips the CSRF check, so only tokens may count there.');
    }

    #[DataProvider('stores')]
    public function test_no_objects_come_back_from_the_cache(string $store): void
    {
        config(['cache.stores.file.path' => storage_path('framework/testing/cache-'.uniqid())]);
        $cache = Cache::store($store);

        $cache->put('list', ['a' => [1, 2.5, null, true]], 60);
        $cache->put('object', new stdClass, 60);

        $this->assertSame(['a' => [1, 2.5, null, true]], $cache->get('list'));
        $this->assertNotInstanceOf(stdClass::class, $cache->get('object'));
        $cache->flush();
    }

    /** @return array<string, array{string}> */
    public static function stores(): array
    {
        return ['in tests' => ['array'], 'in browser tests' => ['database'], 'files' => ['file']];
    }

    public function test_a_taste_profile_is_the_same_from_the_cache(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create();
        $anime->genres()->attach(Genre::factory()->count(2)->create());
        UserAnimeList::factory()->create(['user_id' => $user->id, 'anime_id' => $anime->id, 'status' => UserAnimeList::STATUS_COMPLETED, 'score' => 9]);
        $service = app(TasteProfileService::class);

        $first = $service->for($user);
        DB::enableQueryLog();
        $second = $service->for($user);

        $this->assertSame([], DB::getQueryLog());
        $this->assertEquals($first, $second);
        $this->assertCount(2, $second->genreAffinity);
        $this->assertSame([$anime->id], $second->seenAnimeIds);
    }

    public function test_myanimelist_tokens_are_stored_encrypted(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['mal_access_token' => 'access', 'mal_refresh_token' => 'refresh'])->save();

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString('access', $row->mal_access_token);
        $this->assertStringNotContainsString('refresh', $row->mal_refresh_token);
        $this->assertSame(['access', 'refresh'], [$user->fresh()->mal_access_token, $user->fresh()->mal_refresh_token]);
    }
}
