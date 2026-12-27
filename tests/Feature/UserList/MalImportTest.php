<?php

namespace Tests\Feature\UserList;

use App\Jobs\ProcessMalImport;
use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\AniListClient;
use App\Services\MalExportService;
use App\Services\MalImportService;
use App\Support\RunningImport;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Card 6678: what an import says before, during and after.
 */
class MalImportTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_the_preview_marks_every_title(): void
    {
        $this->onList(101);
        Anime::factory()->create(['mal_id' => 102]);

        $this->upload($this->xml($this->title(101), $this->title(102), $this->title(103), $this->title(null, title: 'No number')))
            ->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonPath('counts', ['on_list' => 1, 'new' => 1, 'look_up' => 1, 'not_found' => 1])
            ->assertJsonPath('entries.*.state', ['on_list', 'new', 'look_up', 'not_found']);
    }

    public function test_the_preview_has_every_title_and_someone_elses_list_doesnt_count(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 1]);
        UserAnimeList::factory()->for($anime)->create();
        $titles = array_map(fn (int $id) => $this->title($id), range(1, 45));

        $this->upload($this->xml(...$titles))->assertJsonCount(45, 'entries')->assertJsonPath('entries.0.state', 'new');
    }

    public function test_titles_on_the_list_are_left_alone_and_named(): void
    {
        $entry = $this->onList(101, ['status' => 'completed', 'progress' => 25, 'score' => 9]);
        Anime::factory()->create(['mal_id' => 102]);

        $this->import($this->xml(
            $this->title(101, title: 'Old friend', status: 'Watching', episodes: 10),
            $this->title(102, title: 'New one'),
            $this->title(null, title: 'No number'),
        ))
            ->assertJsonPath('result.imported', 1)
            ->assertJsonPath('result.updated', 0)
            ->assertJsonPath('result.skipped_titles', ['Old friend'])
            ->assertJsonPath('result.not_found', [['mal_id' => null, 'title' => 'No number']])
            ->assertJsonPath('result.errors', 1);

        $this->assertSame(['completed', 25, 9], [$entry->fresh()->status, $entry->fresh()->progress, $entry->fresh()->score]);
    }

    public function test_overwriting_replaces_values_but_a_blank_keeps_what_is_there(): void
    {
        $values = ['status' => 'completed', 'progress' => 25, 'score' => 9, 'started_at' => '2025-01-02', 'completed_at' => '2025-02-03', 'notes' => 'Mine'];
        $blank = $this->onList(101, $values);
        $filled = $this->onList(102, $values);

        $this->import($this->xml(
            $this->title(101, status: 'Watching', episodes: 10),
            $this->title(102, status: 'Watching', episodes: 10, score: 4, start: '2026-03-04', finish: '2026-04-05', comments: 'Theirs'),
        ), overwrite: true)
            ->assertJsonPath('result.imported', 2)
            ->assertJsonPath('result.updated', 2)
            ->assertJsonPath('result.skipped', 0);

        $read = fn (UserAnimeList $entry) => [
            $entry->status, $entry->progress, $entry->score,
            $entry->started_at?->toDateString(), $entry->completed_at?->toDateString(), $entry->notes,
        ];
        $this->assertSame(['watching', 10, 9, '2025-01-02', '2025-02-03', 'Mine'], $read($blank->fresh()));
        $this->assertSame(['watching', 10, 4, '2026-03-04', '2026-04-05', 'Theirs'], $read($filled->fresh()));
    }

    public function test_a_title_removed_earlier_starts_again_from_the_file(): void
    {
        $entry = $this->onList(101, ['score' => 9, 'notes' => 'Old note']);
        $entry->delete();

        $this->import($this->xml($this->title(101, status: 'Watching', episodes: 3)))->assertJsonPath('result.updated', 0);

        $fresh = $this->user->animeList()->sole();
        $this->assertSame(['watching', 3, 0, null], [$fresh->status, $fresh->progress, $fresh->score, $fresh->notes]);
    }

    public function test_notes_go_out_and_come_back_in(): void
    {
        $note = "Rewatch with \"Kaori\" & <b>Tom</b>\nEpisode 7 ]]> made me cry 😭\x0B";
        $this->onList(101, ['notes' => $note]);
        $this->onList(102, ['notes' => null]);

        $xml = app(MalExportService::class)->generate($this->user);
        $this->assertSame(2, substr_count($xml, '<my_comments'));

        $other = User::factory()->create();
        $this->actingAs($other);
        $this->import($xml)->assertJsonPath('result.imported', 2);

        $notes = $other->animeList()->with('anime')->get()->pluck('notes', 'anime.mal_id');
        $this->assertSame(str_replace("\x0B", '', $note), $notes[101]);
        $this->assertNull($notes[102]);
    }

    public function test_a_long_comment_is_cut_to_what_our_own_form_takes(): void
    {
        Anime::factory()->create(['mal_id' => 101]);

        $this->import($this->xml($this->title(101, comments: str_repeat('é', 3000))));

        $this->assertSame(UserAnimeList::MAX_NOTES_LENGTH, mb_strlen($this->user->animeList()->sole()->notes));
    }

    public function test_a_broken_date_is_no_date(): void
    {
        Anime::factory()->create(['mal_id' => 101]);

        $this->import($this->xml($this->title(101, start: '2026-02-31', finish: 'yesterday')))->assertJsonPath('result.imported', 1);

        $this->assertNull($this->user->animeList()->sole()->started_at);
        $this->assertNull($this->user->animeList()->sole()->completed_at);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongFiles(): array
    {
        return [
            'a picture' => ["\x89PNG\r\n\x1a\n\0\0\0\rIHDR", "This isn't a list file. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'a DOCTYPE' => ['<!DOCTYPE myanimelist><myanimelist><anime/></myanimelist>', "This isn't a list file. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'a DOCTYPE inside another' => ['<!DOCT<!DOCTYPE x>YPE myanimelist [<!ENTITY a "aaaa">]><myanimelist><anime><series_title>&a;</series_title></anime></myanimelist>', "This isn't a list file. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'a DOCTYPE with entities' => ['<!DOCTYPE myanimelist [<!ENTITY a "aaaa">]><myanimelist><anime><series_title>&a;</series_title></anime></myanimelist>', "This isn't a list file. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'UTF-16 with a mark' => ["\xFF\xFE".mb_convert_encoding('<!DOCTYPE myanimelist><myanimelist><anime/></myanimelist>', 'UTF-16LE', 'UTF-8'), "This isn't a list file. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'UTF-16 without one' => [mb_convert_encoding('<?xml version="1.0" encoding="UTF-16LE"?><myanimelist><anime/></myanimelist>', 'UTF-16LE', 'UTF-8'), "This isn't a list file. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'nothing in it' => ['', 'This file is empty. Choose the .xml or .xml.gz file you exported from MyAnimeList.'],
            'another XML' => ['<?xml version="1.0"?><rss><channel/></rss>', "This XML file isn't a MyAnimeList export. Choose the .xml or .xml.gz file you exported from MyAnimeList."],
            'an empty list' => ['<myanimelist><myinfo/></myanimelist>', 'There are no anime in this file, so there is nothing to import.'],
            'a manga list' => ['<myanimelist><manga><manga_title>Berserk</manga_title></manga></myanimelist>', 'This is a manga list. AniTrack only keeps anime: choose "Anime List" when you export from MyAnimeList.'],
        ];
    }

    #[DataProvider('wrongFiles')]
    public function test_a_wrong_file_is_explained(string $content, string $message): void
    {
        $this->upload($content)->assertUnprocessable()->assertJsonPath('message', $message);
    }

    // Card 7120: what one person can make the import do.
    public function test_a_list_nobody_has_is_refused(): void
    {
        $service = app(MalImportService::class);
        $service->maxEntries = 2;
        $this->instance(MalImportService::class, $service);

        $this->upload($this->xml($this->title(1), $this->title(2)))->assertOk();
        $this->upload($this->xml($this->title(1), $this->title(2), $this->title(3)))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'There are too many titles in this file (2 at most).');
    }

    public function test_a_very_long_title_is_cut(): void
    {
        $title = $this->upload($this->xml($this->title(1, title: str_repeat('é', 5000))))->json('entries.0.title');

        $this->assertSame(255, mb_strlen($title));
    }

    public function test_only_so_many_unknown_titles_are_looked_up(): void
    {
        Queue::fake();
        $service = app(MalImportService::class);
        $service->maxLookUps = 2;
        $this->instance(MalImportService::class, $service);
        Anime::factory()->create(['mal_id' => 101]);

        $upload = $this->upload($this->xml($this->title(901), $this->title(902), $this->title(901), $this->title(903), $this->title(101)))
            ->assertJsonPath('entries.*.state', ['look_up', 'look_up', 'look_up', 'not_found', 'new']);

        $asked = [];
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('paginatedQuery')->andReturnUsing(function (string $query, array $variables) use (&$asked) {
            $asked = [...$asked, ...$variables['malIds']];

            return (fn () => yield ['media' => []])();
        });
        $this->instance(AniListClient::class, $client);
        $result = $service->importEntries($this->user, $service->getPreview($this->user->id, $upload->json('token')), false);

        $this->assertSame([901, 902], $asked);
        $this->assertSame([1, 4], [$result['imported'], count($result['not_found'])]);
    }

    public function test_a_new_upload_replaces_the_last_preview_but_not_a_running_one(): void
    {
        Queue::fake();
        $service = app(MalImportService::class);
        $first = $this->upload($this->xml($this->title(1)))->json('token');
        $second = $this->upload($this->xml($this->title(2)))->json('token');

        $this->assertNull($service->getPreview($this->user->id, $first));
        $this->postJson('/import/confirm', ['token' => $second])->assertJsonPath('status', 'pending');
        $this->upload($this->xml($this->title(3)))->assertOk();
        $this->assertNotNull($service->getPreview($this->user->id, $second));
    }

    public function test_uploads_and_imports_have_a_limit_for_each_person(): void
    {
        $file = $this->xml($this->title(1));
        for ($i = 0; $i < 10; $i++) {
            $this->upload($file)->assertOk();
            $this->postJson('/import/confirm', ['token' => 'gone'])->assertUnprocessable();
        }

        $this->upload($file)->assertTooManyRequests()->assertJsonPath('message', 'Too many tries. Please wait 10 minutes and try again.');
        $this->postJson('/import/confirm', ['token' => 'gone'])->assertTooManyRequests();
        $this->getJson('/import/status')->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->upload($file)->assertOk();
    }

    public function test_the_log_gets_numbers_and_never_titles_or_notes(): void
    {
        Anime::factory()->create(['mal_id' => 101]);
        $lines = [];
        Log::listen(function (MessageLogged $line) use (&$lines) {
            $lines[] = $line->message.' '.json_encode($line->context);
        });
        UserAnimeList::saving(function () {
            throw new QueryException('sqlite', 'insert into t values (?)', ['Secret note'], new \PDOException('Secret note'));
        });

        $this->import($this->xml($this->title(101, title: 'Secret show', comments: 'Secret note'), $this->title(null, title: 'Secret unknown')))
            ->assertJsonPath('result.failed', ['Secret show'])
            ->assertJsonPath('result.not_found.0.title', 'Secret unknown');

        $log = implode("\n", $lines);
        $this->assertStringContainsString('MAL import: unmatched anime {"user_id":'.$this->user->id.',"count":1}', $log);
        $this->assertStringContainsString('MAL import: entries not saved', $log);
        $this->assertStringNotContainsString('Secret', $log);
    }

    public function test_a_queued_import_can_be_found_again_until_its_result_was_seen(): void
    {
        Queue::fake();
        Anime::factory()->create(['mal_id' => 101]);
        $token = $this->upload($this->xml($this->title(101), $this->title(999)))->json('token');

        $this->get('/import')->assertInertia(fn (Assert $page) => $page->where('running', null));
        $this->postJson('/import/confirm', ['token' => $token])->assertJsonPath('status', 'pending');
        $this->get('/import')->assertInertia(fn (Assert $page) => $page->where('running.status', 'pending')->where('running.total', 2));

        // A second one has to wait.
        $second = $this->upload($this->xml($this->title(998)))->json('token');
        $this->postJson('/import/confirm', ['token' => $second])->assertConflict();

        // Nobody else sees it.
        $this->actingAs(User::factory()->create())->getJson('/import/status')->assertNotFound();
        $this->actingAs($this->user);

        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('paginatedQuery')->andReturn((fn () => yield ['media' => []])());
        $this->instance(AniListClient::class, $client);
        $this->app->call([new ProcessMalImport($this->user->id, $token, false), 'handle']);

        // Checking doesn't use the result up, in case an answer gets lost on the way.
        foreach ([1, 2] as $ignored) {
            $this->getJson('/import/status')
                ->assertJsonPath('status', 'done')
                ->assertJsonPath('result.imported', 1)
                ->assertJsonPath('result.not_found.0.mal_id', 999);
        }
        $this->get('/import')->assertInertia(fn (Assert $page) => $page->where('running.status', 'done'));
        $this->get('/import')->assertInertia(fn (Assert $page) => $page->where('running', null));
    }

    public function test_an_import_that_fails_says_so_and_lets_you_try_again(): void
    {
        Queue::fake();
        (new ProcessMalImport($this->user->id, 'tok', false))->failed(new RuntimeException('boom'));

        $this->getJson('/import/status')->assertJsonPath('status', 'failed');

        $token = $this->upload($this->xml($this->title(999)))->json('token');
        $this->postJson('/import/confirm', ['token' => $token])->assertJsonPath('status', 'pending');
    }

    public function test_the_queued_import_reports_its_progress_and_keeps_ready_to_watch(): void
    {
        $ready = $this->onList(1, ['status' => 'ready_to_watch', 'progress' => 0]);
        Anime::factory()->count(119)->sequence(fn ($sequence) => ['mal_id' => $sequence->index + 2])->create();
        $entries = array_map(fn (int $id) => ['mal_id' => $id, 'title' => "T{$id}", 'status' => 'plan_to_watch', 'score' => 0, 'progress' => 0, 'started_at' => null, 'completed_at' => null], range(1, 120));

        $seen = [];
        app(MalImportService::class)->importEntries($this->user, $entries, true, function (string $status, int $done) use (&$seen) {
            $seen[] = [$status, $done];
        });

        $this->assertSame([['processing', 50], ['processing', 100], ['processing', 120]], $seen);
        $this->assertSame('ready_to_watch', $ready->fresh()->status);
        $this->assertSame(120, $this->user->animeList()->count());
    }

    public function test_a_lost_preview_ends_the_import(): void
    {
        RunningImport::put($this->user->id, 'tok', 'pending', 0, 5);
        Cache::forget("mal_import:{$this->user->id}:tok");

        $this->app->call([new ProcessMalImport($this->user->id, 'tok', false), 'handle']);

        $this->getJson('/import/status')->assertJsonPath('status', 'failed');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function onList(int $malId, array $values = []): UserAnimeList
    {
        return UserAnimeList::factory()
            ->for($this->user)
            ->for(Anime::factory()->create(['mal_id' => $malId]))
            ->create($values);
    }

    private function title(?int $malId, string $title = 'Title', string $status = 'Completed', int $episodes = 0, int $score = 0, string $start = '0000-00-00', string $finish = '0000-00-00', string $comments = ''): string
    {
        return "<anime><series_animedb_id>{$malId}</series_animedb_id><series_title><![CDATA[{$title}]]></series_title>"
            ."<my_watched_episodes>{$episodes}</my_watched_episodes><my_start_date>{$start}</my_start_date><my_finish_date>{$finish}</my_finish_date>"
            ."<my_score>{$score}</my_score><my_status>{$status}</my_status><my_comments><![CDATA[{$comments}]]></my_comments></anime>";
    }

    private function xml(string ...$titles): string
    {
        return '<?xml version="1.0" encoding="UTF-8" ?><myanimelist>'.implode('', $titles).'</myanimelist>';
    }

    private function upload(string $content): TestResponse
    {
        return $this->postJson('/import/upload', ['file' => UploadedFile::fake()->createWithContent('animelist.xml', $content)]);
    }

    private function import(string $content, bool $overwrite = false): TestResponse
    {
        return $this->postJson('/import/confirm', [
            'token' => $this->upload($content)->assertOk()->json('token'),
            'overwrite_existing' => $overwrite,
        ])->assertOk()->assertJsonPath('status', 'done');
    }
}
