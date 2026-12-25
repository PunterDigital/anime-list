<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use App\Support\ShareTags;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The og:* and twitter:* tags of shared links (card 6716), without the server renderer. */
class ShareTagsTest extends TestCase
{
    /** @return array<string, string> */
    private function tags(TestResponse $response): array
    {
        preg_match_all('#<meta (?:property|name)="((?:og|twitter):[^"]+)" content="([^"]*)">#', $response->getContent(), $m);
        $this->assertSame(array_unique($m[1]), $m[1], 'A tag is there twice.');

        return array_map(fn ($v) => html_entity_decode($v, ENT_QUOTES), array_combine($m[1], $m[2]));
    }

    public function test_a_page_without_its_own_gets_the_sites_picture(): void
    {
        $tags = $this->tags($this->get('/privacy')->assertOk());

        $this->assertSame('AniTrack', $tags['og:title']);
        $this->assertSame(url(ShareTags::PICTURE), $tags['og:image']);
        $this->assertSame('summary_large_image', $tags['twitter:card']);
        $this->assertSame(url('/privacy'), $tags['og:url']);
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path(ShareTags::PICTURE)), 0, 2));
        $this->assertSame(['1200', '630'], [$tags['og:image:width'], $tags['og:image:height']]);
    }

    public function test_the_title_text_and_address_come_from_the_rendered_head(): void
    {
        $tags = array_column((new ShareTags)->tags(
            '<title data-inertia="">Cats &amp; dogs &gt; all — AniTrack</title>'
            .'<meta name="robots" content="index" data-inertia="">'
            .'<meta name="description" content="&quot;A&quot; > B" data-inertia="">'
            .'<link rel="canonical" href="https://example.test/x" data-inertia="">'
        ), 2, 1);

        $this->assertSame('Cats & dogs > all — AniTrack', $tags['og:title']);
        $this->assertSame('"A" > B', $tags['og:description']);
        $this->assertSame('https://example.test/x', $tags['og:url']);
    }

    public function test_a_public_list_says_whose_it_is_and_how_long(): void
    {
        $user = User::factory()->create(['name' => 'Mika', 'list_is_public' => true, 'avatar_url' => null]);
        UserAnimeList::factory()->count(2)->for($user)->create(['is_private' => false]);
        UserAnimeList::factory()->for($user)->create(['is_private' => true]);

        $tags = $this->tags($this->get("/user/{$user->username}/list")->assertOk());

        $this->assertSame("Mika's anime list, 2 titles", $tags['og:title']);
        $this->assertSame(url(ShareTags::PICTURE), $tags['og:image']);
    }

    public function test_a_private_list_reveals_nothing(): void
    {
        $user = User::factory()->create(['name' => 'Mika', 'list_is_public' => false, 'avatar_url' => 'https://example.test/me.png']);
        UserAnimeList::factory()->for($user)->create();

        $tags = $this->tags($this->get("/user/{$user->username}/list")->assertOk());

        $this->assertSame('AniTrack', $tags['og:title']);
        $this->assertSame(url(ShareTags::PICTURE), $tags['og:image']);
        $this->assertStringNotContainsString('Mika', $tags['og:description']);
    }

    public function test_a_playlist_shows_its_title_maker_size_and_first_cover(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus('playlists', 'everyone');
        $user = User::factory()->create(['username' => 'mika']);
        $playlist = Playlist::factory()->for($user)->public()->create(['title' => 'Gundam order', 'description' => 'Start here.']);
        foreach ([2 => 'second', 1 => 'first'] as $position => $cover) {
            PlaylistItem::factory()->for($playlist)->create([
                'position' => $position,
                'anime_id' => Anime::factory()->create(['cover_image_large' => "https://example.test/{$cover}.jpg"])->id,
            ]);
        }

        $tags = $this->tags($this->get("/playlist/{$playlist->slug}")->assertOk());

        $this->assertSame('Gundam order', $tags['og:title']);
        $this->assertSame('By mika, 2 anime. Start here.', $tags['og:description']);
        $this->assertSame('https://example.test/first.jpg', $tags['og:image']);
        $this->assertSame('summary', $tags['twitter:card']);
        $this->assertArrayNotHasKey('og:image:width', $tags);

        $playlist->update(['is_public' => false]);
        app()->forgetScopedInstances(); // a new request
        $private = $this->get("/playlist/{$playlist->slug}")->assertForbidden();
        $this->assertSame('AniTrack', $this->tags($private)['og:title']);
        $private->assertDontSee('Gundam order');
    }

    public function test_an_anime_page_uses_the_banner_or_a_small_card_with_the_cover(): void
    {
        $wide = Anime::factory()->create(['banner_image' => 'https://example.test/banner.jpg']);
        $tags = $this->tags($this->get("/anime/{$wide->slug}")->assertOk());
        $this->assertSame('https://example.test/banner.jpg', $tags['og:image']);
        $this->assertSame('summary_large_image', $tags['twitter:card']);

        $narrow = Anime::factory()->create(['banner_image' => null, 'cover_image_large' => 'https://example.test/cover.jpg']);
        $tags = $this->tags($this->get("/anime/{$narrow->slug}")->assertOk());
        $this->assertSame('https://example.test/cover.jpg', $tags['og:image']);
        $this->assertSame('summary', $tags['twitter:card']);
    }
}
