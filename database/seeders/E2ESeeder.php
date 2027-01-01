<?php

namespace Database\Seeders;

use App\Models\AiringSchedule;
use App\Models\Anime;
use App\Models\BlogPost;
use App\Models\Character;
use App\Models\CharacterVoiceActor;
use App\Models\Genre;
use App\Models\Person;
use App\Models\Recommendation;
use App\Models\Studio;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\FeatureFlagService;
use Database\Seeders\Concerns\RefusesLiveSites;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data for the Playwright E2E suite (tests/e2e). Runs against a throwaway
 * SQLite file, never a real database.
 */
class E2ESeeder extends Seeder
{
    use RefusesLiveSites;

    public const USER_EMAIL = 'e2e@example.com';

    public const USER_PASSWORD = 'e2e-password';

    public const HIDDEN_SLUG = 'hidden-e2e-show';

    public const ADMIN_EMAIL = 'e2e-admin@example.com';

    public const NSFW_SLUG = 'nsfw-e2e-show';

    public const RATED_SLUG = 'rated-e2e-show';

    public const UNRATED_SLUG = 'unrated-e2e-show';

    public const BLOG_SLUG = 'welcome-to-the-anitrack-blog';

    public const BLOG_DRAFT_SLUG = 'unfinished-draft';

    public const BLOG_TABLE_SLUG = 'release-calendar-e2e';

    public const TRAILER_SLUG = 'trailer-e2e-show';

    public const TRAILER_VIDEO_ID = 'e2eTrailer1';

    public const SLUGLESS_TITLE = 'Slugless E2E Show';

    public const RESET_TOKEN = 'e2e-reset-token';

    public function run(): void
    {
        $this->refuseLiveSites();

        User::factory()->create([
            'name' => 'E2E User',
            'username' => 'e2e-user',
            'email' => self::USER_EMAIL,
            'password' => self::USER_PASSWORD,
        ]);

        $titles = [
            ['Frieren Beyond Journeys End', 'Sousou no Frieren'],
            ['Cowboy Bebop', 'Cowboy Bebop'],
            ['Mob Psycho 100', 'Mob Psycho 100'],
        ];

        foreach ($titles as $i => [$english, $romaji]) {
            Anime::factory()->finished()->create([
                'title_english' => $english,
                'title_romaji' => $romaji,
                // Their real numbers on MyAnimeList, for import.spec.ts (card 6678).
                'mal_id' => [52991, 1, 32182][$i],
                'format' => 'TV',
                'episodes' => 12,
                // The CSP only allows AniList image hosts, so no placeholder URLs.
                'cover_image_large' => null,
                'cover_image_medium' => null,
                'banner_image' => null,
                // Formatting tags with attributes: the page must keep the tags and drop the attributes.
                'synopsis' => '<p onclick="window.synopsisClicked = true" style="color: red">'
                    .str_repeat("A story used by the end-to-end tests ({$english}). ", 20)
                    ."<i class=\"seed\" title=\"x\">{$english}</i></p>",
                'popularity' => 300_000 - $i * 1000,
                'trending' => 900 - $i * 10,
            ]);
        }

        // A page hidden by an admin (451), recommending two of the anime above.
        $hidden = Anime::factory()->finished()->create([
            'title_english' => 'Hidden E2E Show',
            'title_romaji' => 'Hidden E2E Show',
            'slug' => self::HIDDEN_SLUG,
            'cover_image_large' => null,
            'cover_image_medium' => null,
            'banner_image' => null,
            'synopsis' => 'Hidden synopsis that must never be shown.',
            'hidden_at' => now(),
            'hidden_reason' => 'E2E takedown',
        ]);
        foreach (['cowboy-bebop' => 90, 'mob-psycho-100' => 50] as $slug => $rating) {
            Recommendation::create([
                'anime_id' => $hidden->id,
                'recommended_anime_id' => Anime::where('slug', $slug)->value('id'),
                'source' => 'anilist',
                'rating' => $rating,
            ]);
        }

        app(FeatureFlagService::class)->setGlobalStatus('error-pages', 'everyone');

        // Card 4198: an admin, and a title nsfw.spec.ts marks NSFW.
        User::factory()->admin()->create([
            'name' => 'E2E Admin',
            'username' => 'e2e-admin',
            'email' => self::ADMIN_EMAIL,
            'password' => self::USER_PASSWORD,
        ]);
        Anime::factory()->finished()->create([
            'title_english' => 'Nsfw E2E Show',
            'title_romaji' => 'Nsfw E2E Show',
            'slug' => self::NSFW_SLUG,
            'format' => 'TV',
            'episodes' => 12,
            'cover_image_large' => null,
            'cover_image_medium' => null,
            'banner_image' => null,
            'synopsis' => 'A show the NSFW end-to-end test marks.',
            'popularity' => 1000,
        ]);

        // Card 4476: the AniTrack rating. Ten users score one title (8.4 on
        // average) and nine score another (too few, "No Rating Yet"). Their
        // own titles, so the smoke spec's list edits never move these numbers.
        app(FeatureFlagService::class)->setGlobalStatus('anitrack-rating', 'everyone');
        $rated = $this->ratingTitle('Rated E2E Show', self::RATED_SLUG);
        $unrated = $this->ratingTitle('Unrated E2E Show', self::UNRATED_SLUG);
        foreach ([8, 8, 8, 8, 8, 8, 9, 9, 9, 9] as $i => $score) {
            $rater = User::factory()->create([
                'name' => "E2E Rater {$i}",
                'username' => "e2e-rater-{$i}",
                'email' => "e2e-rater-{$i}@example.com",
            ]);
            // Private entries count too; only the average and the count are shown.
            $rater->animeList()->create([
                'anime_id' => $rated->id,
                'status' => UserAnimeList::STATUS_COMPLETED,
                'score' => $score,
                'is_private' => $i % 2 === 0,
            ]);
            if ($i < 9) {
                $rater->animeList()->create([
                    'anime_id' => $unrated->id,
                    'status' => UserAnimeList::STATUS_COMPLETED,
                    'score' => $score,
                ]);
            }
        }
        // An entry without a score doesn't count.
        User::where('email', self::USER_EMAIL)->firstOrFail()->animeList()->create([
            'anime_id' => $unrated->id,
            'status' => UserAnimeList::STATUS_PLAN_TO_WATCH,
            'score' => 0,
        ]);

        // Card 4481: the public blog. One published post and one draft
        // (blog-public.spec.ts, ssr.spec.ts); blog-admin.spec.ts adds and
        // deletes its own posts next to them.
        app(FeatureFlagService::class)->setGlobalStatus('blog', 'everyone');
        $admin = User::where('email', self::ADMIN_EMAIL)->firstOrFail();
        $published = BlogPost::factory()->create([
            'title' => 'Welcome to the AniTrack Blog',
            'slug' => self::BLOG_SLUG,
            'excerpt' => 'What we will write about here.',
            'body' => "## What to expect\n\nSeasonal picks, guides and **news**.\n\n### Staying in touch\n\nFollow the feed.",
            'seo_title' => 'Welcome to the AniTrack Blog (SEO)',
            'meta_description' => 'Seasonal picks, guides and news from AniTrack.',
        ]);
        $published->forceFill([
            'status' => BlogPost::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'author_id' => $admin->id,
        ])->save();
        BlogPost::factory()->create([
            'title' => 'Unfinished Draft',
            'slug' => self::BLOG_DRAFT_SLUG,
        ])->forceFill(['author_id' => $admin->id])->save();

        // Card 4505: a title without a slug (some AniList entries have none);
        // its admin edit page crashed on route('anime.show').
        // Model events always fill a slug, so it's cleared with a query
        // update, as a bulk write would leave it.
        $slugless = Anime::factory()->finished()->create([
            'title_english' => self::SLUGLESS_TITLE,
            'title_romaji' => self::SLUGLESS_TITLE,
            'slug' => null,
            'format' => 'TV',
            'episodes' => 12,
            'cover_image_large' => null,
            'cover_image_medium' => null,
            'banner_image' => null,
            'synopsis' => 'A title without a slug.',
            'popularity' => 1,
        ]);
        Anime::query()->whereKey($slugless->id)->update(['slug' => null]);

        // Card 5244: a published post with a Markdown table (blog-public.spec.ts).
        // Older than the welcome post, so that one stays first on /blog.
        BlogPost::factory()->create([
            'title' => 'Release Calendar E2E',
            'slug' => self::BLOG_TABLE_SLUG,
            'excerpt' => 'A month of releases.',
            'body' => "## Calendar\n\n| Date | Release |\n| --- | --- |\n"
                ."| Fri 4 Dec | Steel Ball Run finale (Netflix) |\n"
                ."| Sat 19 to Sun 20 Dec | Jump Festa 2027 |\n"
                ."| Weekly all month | Firefly Wedding, Even the Student Council Has Its Holes!, Black Clover S2, Blue Box S2, Dragon Ball Super: Beerus |\n",
        ])->forceFill([
            'status' => BlogPost::STATUS_PUBLISHED,
            'published_at' => now()->subDays(3),
            'author_id' => $admin->id,
        ])->save();

        // Card 5704: a title with a YouTube trailer, so the Trailer tab (the first
        // tab) shows the click-to-play facade (trailer.spec.ts, ssr.spec.ts).
        $this->ratingTitle('Trailer E2E Show', self::TRAILER_SLUG)
            ->forceFill(['trailer_url' => 'https://www.youtube.com/watch?v='.self::TRAILER_VIDEO_ID])
            ->save();

        // Card 5710: a genre and a studio, so the browse filters have options
        // that must survive an Inertia visit (once props, lighter-pages.spec.ts).
        $kumo = $this->ratingTitle('Kumo E2E Show', 'kumo-e2e-show');
        $kumo->genres()->attach(Genre::factory()->create(['name' => 'Kumo Genre'])->id);
        $kumo->studios()->attach(Studio::factory()->create(['name' => 'Kumo Studio', 'is_animation_studio' => true])->id, ['is_main' => true]);

        // Card 5718: a public list longer than one render slice (120), for
        // big-list.spec.ts. Popularity 0 keeps these at the end of /anime;
        // 125 is the most recently updated, so 001-005 (watching) start hidden.
        $shelf = User::factory()->create([
            'name' => 'Shelf E2E',
            'username' => 'shelf-e2e',
            'email' => 'shelf-e2e@example.com',
            'list_is_public' => true,
        ]);
        foreach (range(1, 125) as $n) {
            $anime = Anime::factory()->finished()->create([
                'title_romaji' => sprintf('Shelf E2E %03d', $n),
                'title_english' => null,
                'slug' => sprintf('shelf-e2e-%03d', $n),
                'cover_image_large' => null,
                'cover_image_medium' => null,
                'banner_image' => null,
                'popularity' => 0,
                'is_adult' => false,
            ]);
            UserAnimeList::factory()->create([
                'user_id' => $shelf->id,
                'anime_id' => $anime->id,
                'status' => $n <= 5 ? UserAnimeList::STATUS_WATCHING : UserAnimeList::STATUS_COMPLETED,
                'updated_at' => now()->subMinutes(126 - $n),
            ]);
        }

        // Card 6406: something on /schedule and home's "recently updated", for the countdowns
        // in the server HTML (ssr.spec.ts). The last one is on this week or the next.
        $airing = $this->ratingTitle('Airing E2E Show', 'airing-e2e-show');
        // Card 6509: the only seeded title with a cover, from this server, so ssr.spec.ts can see when it downloads.
        $airing->forceFill([
            'popularity' => 0,
            'aired_from' => '2026-01-01',
            'cover_image_large' => '/icons/shiori-192.png?cover',
        ])->save();
        foreach ([[1, now()->subHours(3)], [2, now()->addMinutes(100)], [3, now()->addDays(3)]] as [$episode, $airsAt]) {
            AiringSchedule::create([
                'anime_id' => $airing->id,
                'anilist_airing_id' => 990000 + $episode,
                'episode' => $episode,
                'airs_at' => $airsAt,
            ]);
        }

        // Card 6505: a voice actor, the studio pages and a profile, whose numbers and dates
        // a browser in another country would write differently (ssr.spec.ts).
        app(FeatureFlagService::class)->setGlobalStatus('voice-actor-pages', 'everyone');
        app(FeatureFlagService::class)->setGlobalStatus('studio-pages', 'everyone');
        app(FeatureFlagService::class)->setGlobalStatus('landing-page', 'everyone');
        // Card 8607: visitors get the new front page, and /welcome leads to it.
        app(FeatureFlagService::class)->setGlobalStatus('one-front-page', 'everyone');
        $voice = Person::factory()->create([
            'name_full' => 'Voice E2E',
            'image_large' => null,
            'image_medium' => null,
            'birthdate' => '1990-05-01',
        ]);
        $voice->forceFill(['role_count' => 1])->save();
        CharacterVoiceActor::create([
            'anime_id' => $kumo->id,
            // A long name, so layout.spec.ts sees it on a narrow phone.
            'character_id' => Character::factory()->create(['name_full' => 'Bartholomew Featherstonehaugh', 'image_large' => null, 'image_medium' => null])->id,
            'person_id' => $voice->id,
            'language' => 'Japanese',
        ]);
        $far = User::factory()->create([
            'name' => 'Far E2E',
            'username' => 'far-e2e',
            'email' => 'far-e2e@example.com',
            'list_is_public' => true,
            'created_at' => '2026-01-02 03:00:00',
        ]);
        // No total: 1,234 of 12 episodes would count as 12 (card 6677).
        $endless = $this->ratingTitle('Endless E2E Show', 'endless-e2e-show');
        $endless->forceFill(['episodes' => null, 'popularity' => 0])->save();
        UserAnimeList::factory()->create([
            'user_id' => $far->id,
            'anime_id' => $endless->id,
            'status' => UserAnimeList::STATUS_WATCHING,
            'progress' => 1234,
        ]);

        // Their /settings lists a passkey and an API token, both with dates (card 6516).
        app(FeatureFlagService::class)->activateForUser('public-api', $far);
        $far->passkeys()->forceCreate([
            'name' => 'Far E2E passkey',
            'credential_id' => 'far-e2e-credential',
            'credential' => [],
            'created_at' => '2026-01-02 03:00:00',
        ]);
        $far->createToken('Far E2E token')->accessToken->forceFill([
            'created_at' => '2026-01-02 03:00:00',
            'last_used_at' => '2026-01-03 04:30:00',
        ])->save();

        // Card 6664: still on UTC without having picked it (schedule.spec.ts).
        foreach (['zone-yes-e2e', 'zone-no-e2e'] as $username) {
            User::factory()->create(['name' => 'Zone E2E', 'username' => $username, 'email' => "{$username}@example.com", 'timezone' => 'UTC']);
        }

        // Card 6603: an empty list for ready-to-watch.spec.ts.
        User::factory()->create([
            'name' => 'Offline E2E',
            'username' => 'offline-e2e',
            'email' => 'offline-e2e@example.com',
            'list_is_public' => true,
        ]);

        // Card 6682: has the multi-filters flag.
        $browse = User::factory()->create([
            'name' => 'Browse E2E',
            'username' => 'browse-e2e',
            'email' => 'browse-e2e@example.com',
        ]);
        app(FeatureFlagService::class)->activateForUser('multi-filters', $browse);

        // On for everyone on the live site, so the checks that go through every public
        // page see them too (card 6684).
        foreach (['company-pages', 'public-api', 'playlists', 'landing-page'] as $flag) {
            app(FeatureFlagService::class)->setGlobalStatus($flag, 'everyone');
        }

        // Cards 6666, 6667, 6714: a list of its own for list-actions.spec.ts. "First" is the last
        // one by "Recently updated", so a card that moved after +1 would show.
        $tracker = User::factory()->create([
            'name' => 'Tracker E2E',
            'username' => 'tracker-e2e',
            'email' => 'tracker-e2e@example.com',
        ]);
        foreach (['Third' => 3, 'Second' => 2, 'First' => 1] as $name => $n) {
            UserAnimeList::factory()->create([
                'user_id' => $tracker->id,
                'anime_id' => $this->ratingTitle("Track E2E {$name}", 'track-e2e-'.strtolower($name))->id,
                'status' => UserAnimeList::STATUS_WATCHING,
                'progress' => 2,
                'score' => 0,
                'updated_at' => now()->subDays(10 - $n),
            ]);
        }
        $this->ratingTitle('Track E2E New', 'track-e2e-new');
        // Card 7024: changed twice and reloaded at once (list-leaving.spec.ts).
        $quick = User::factory()->create(['name' => 'Quick E2E', 'username' => 'quick-e2e', 'email' => 'quick-e2e@example.com']);
        UserAnimeList::factory()->create([
            'user_id' => $quick->id,
            'anime_id' => $this->ratingTitle('Leaving E2E Show', 'leaving-e2e-show')->id,
            'status' => UserAnimeList::STATUS_WATCHING,
            'progress' => 2,
            'score' => 0,
        ]);
        $this->ratingTitle('Rules E2E Show', 'rules-e2e-show');
        User::factory()->create(['name' => 'Rules E2E', 'username' => 'rules-e2e', 'email' => 'rules-e2e@example.com']);
        app(FeatureFlagService::class)->activateForUser('playlists', $tracker);

        // Card 6679: home's "Continue watching" (continue-watching.spec.ts).
        $watcher = User::factory()->create(['name' => 'Watcher E2E', 'username' => 'watcher-e2e', 'email' => 'watcher-e2e@example.com']);
        app(FeatureFlagService::class)->activateForUser('continue-watching', $watcher);
        app(FeatureFlagService::class)->activateForUser('picked-for-you', $watcher);
        foreach (['Older' => ['watching', 3], 'Newer' => ['watching', 10], 'Planned' => ['plan_to_watch', 0]] as $name => [$status, $progress]) {
            UserAnimeList::factory()->create([
                'user_id' => $watcher->id,
                'anime_id' => $this->ratingTitle("Continue E2E {$name}", 'continue-e2e-'.strtolower($name))->id,
                'status' => $status,
                'progress' => $progress,
                'score' => 0,
                'updated_at' => now()->subDays($name === 'Older' ? 5 : 2),
            ]);
        }

        // Card 6662: switches the list between public and private (list-visibility.spec.ts).
        $visibility = User::factory()->create([
            'name' => 'Visibility E2E',
            'username' => 'visibility-e2e',
            'email' => 'visibility-e2e@example.com',
            'list_is_public' => true,
        ]);
        UserAnimeList::factory()->create([
            'user_id' => $visibility->id,
            'anime_id' => $kumo->id,
            'status' => UserAnimeList::STATUS_WATCHING,
        ]);

        // Card 6721: the longest display name people can have, for layout.spec.ts.
        $long = User::factory()->create([
            'name' => 'Maximiliana Alexandrina Featherstonehaugh-Cholmondeley-Smythe',
            'username' => 'long-e2e',
            'email' => 'long-e2e@example.com',
            'list_is_public' => true,
        ]);
        UserAnimeList::factory()->create([
            'user_id' => $long->id,
            'anime_id' => $kumo->id,
            'status' => UserAnimeList::STATUS_WATCHING,
        ]);

        // Cards 6675 and 6716: a playlist with three anime for playlists.spec.ts and ssr.spec.ts.
        $curator = User::factory()->create([
            'name' => 'Playlist E2E',
            'username' => 'playlist-e2e',
            'email' => 'playlist-e2e@example.com',
        ]);
        app(FeatureFlagService::class)->activateForUser('playlists', $curator);
        $playlist = $curator->playlists()->create(['title' => 'Watch order E2E', 'is_public' => true]);
        foreach (['first', 'second', 'third'] as $i => $name) {
            $playlist->items()->create([
                'anime_id' => Anime::where('slug', "track-e2e-{$name}")->value('id'),
                'position' => $i + 1,
            ]);
        }

        // Card 6669: an account with a reset link on its way (forgot-password.spec.ts).
        User::factory()->create([
            'name' => 'Forgetful E2E',
            'username' => 'forgetful-e2e',
            'email' => 'forgetful-e2e@example.com',
        ]);
        User::query()->where('email', 'forgetful-e2e@example.com')->sole()->passkeys()->create([
            'name' => "Someone else's key",
            'credential_id' => 'e2e-forgotten-key',
            'credential' => [],
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => 'forgetful-e2e@example.com',
            'token' => Hash::make(self::RESET_TOKEN),
            'created_at' => now(),
        ]);

        // Card 6697: closes its account and brings it back (delete-account.spec.ts).
        app(FeatureFlagService::class)->setGlobalStatus('account-deletion', 'everyone');
        $leaver = User::factory()->create([
            'name' => 'Leaver E2E',
            'username' => 'leaver-e2e',
            'email' => 'leaver-e2e@example.com',
            'list_is_public' => true,
        ]);
        UserAnimeList::factory()->create([
            'user_id' => $leaver->id,
            'anime_id' => $kumo->id,
            'status' => UserAnimeList::STATUS_WATCHING,
        ]);

        // Card 6933: an admin deletes this one (delete-account.spec.ts).
        $removed = User::factory()->create([
            'name' => 'Removed E2E',
            'username' => 'removed-e2e',
            'email' => 'removed-e2e@example.com',
            'created_at' => now()->subYear(),
        ]);
        UserAnimeList::factory()->create([
            'user_id' => $removed->id,
            'anime_id' => $kumo->id,
            'status' => UserAnimeList::STATUS_WATCHING,
        ]);

        // Card 6676: shelf-e2e's list has more genres than one line fits, each on two titles: 001-036.
        // Not on all 125: they are on /top too, whose HTML has a size limit.
        $genres = collect([
            'Action', 'Adventure', 'Comedy', 'Drama', 'Ecchi', 'Fantasy', 'Horror', 'Mahou Shoujo', 'Mecha', 'Music',
            'Mystery', 'Psychological', 'Romance', 'Sci-Fi', 'Slice of Life', 'Sports', 'Supernatural', 'Thriller',
        ])->map(fn (string $name) => Genre::firstOrCreate(['name' => $name])->id);
        Anime::where('slug', 'like', 'shelf-e2e-%')->orderBy('slug')->limit(2 * $genres->count())->get()
            ->each(fn (Anime $anime, int $i) => $anime->genres()->attach($genres[$i % $genres->count()]));

        // Card 7037: /stats (site-stats.spec.ts).
        app(FeatureFlagService::class)->setGlobalStatus('site-stats', 'everyone');

        // Card 7046: connects an AI app (mcp.spec.ts).
        User::factory()->create([
            'name' => 'Assisted E2E',
            'username' => 'mcp-e2e',
            'email' => 'mcp-e2e@example.com',
            'created_at' => now()->subYear(),
        ]);
    }

    private function ratingTitle(string $title, string $slug): Anime
    {
        return Anime::factory()->finished()->create([
            'title_english' => $title,
            'title_romaji' => $title,
            'slug' => $slug,
            'format' => 'TV',
            'episodes' => 12,
            'cover_image_large' => null,
            'cover_image_medium' => null,
            'banner_image' => null,
            'synopsis' => 'A show the AniTrack rating end-to-end test uses.',
            'popularity' => 500,
        ]);
    }
}
