<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Anime;
use App\Models\Studio;
use App\Models\User;
use App\Support\OutsideScripts;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;
use Tighten\Ziggy\Ziggy;

/**
 * Card 5710: Inertia visits leave out the Ziggy route list and the browse
 * filter options the client already has; non-admins get no admin.* or
 * horizon.* route names.
 */
class LighterPagesTest extends TestCase
{
    /** @return array<string, string> */
    private function inertiaHeaders(array $extra = []): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            ...$extra,
        ];
    }

    private function seedBrowse(): void
    {
        $studio = Studio::factory()->create(['name' => 'Sunrise', 'is_animation_studio' => true]);
        foreach (range(1, 30) as $n) {
            $anime = Anime::factory()->create(['is_adult' => false, 'title_romaji' => "Browse {$n}"]);
            $anime->studios()->attach($studio->id, ['is_main' => true]);
        }
    }

    public function test_a_first_load_prints_the_route_list_once_and_no_filter_options(): void
    {
        $this->seedBrowse();

        $response = $this->get('/anime')->assertOk();

        // The server renderer gets it in the page data; the browser only from @routes, without
        // a copy of the route() function that is in our own bundle (card 6406).
        $this->assertArrayHasKey('ziggy', $response->viewData('page')['props']);
        $this->assertSame(1, substr_count($response->getContent(), '"anime.show"'));
        $this->assertStringNotContainsString('missing route model binding', $response->getContent());
        $this->assertStringNotContainsString('Sunrise', $response->getContent());
    }

    public function test_an_inertia_visit_leaves_the_route_list_out(): void
    {
        $this->seedBrowse();

        $json = $this->get('/anime?page=2', [...$this->inertiaHeaders(), OutsideScripts::HEADER => '1'])->assertOk()->json();

        $this->assertSame('AnimeIndexPage', $json['component']);
        $this->assertArrayNotHasKey('ziggy', $json['props']);
        $this->assertNotEmpty($json['props']['anime']['data']);
        $this->assertSame(2, $json['props']['anime']['meta']['current_page']);
    }

    public function test_every_route_name_our_pages_use_is_in_the_public_list(): void
    {
        $public = array_keys((new Ziggy('public'))->toArray()['routes']);
        $used = [];
        foreach (Finder::create()->files()->in(resource_path('js'))->name(['*.vue', '*.ts'])->exclude('Pages/Admin') as $file) {
            preg_match_all('/\broute\(\s*\'([a-z0-9._-]+)\'/i', $file->getContents(), $direct);
            // StudioIndexPage and StudioDetailPage pick theirs from a list of labels.
            preg_match_all('/Route: \'([a-z0-9._-]+)\'/i', $file->getContents(), $labels);
            $used = [...$used, ...$direct[1], ...$labels[1]];
        }
        $used = array_filter(array_unique($used), fn (string $name) => ! str_starts_with($name, 'admin.'));

        $this->assertGreaterThan(30, count($used));
        $this->assertContains('studios.index', $used);
        $this->assertSame([], array_values(array_diff($used, $public)));
        $this->assertNotContains('api.v1.list.index', $public);
    }

    public function test_guests_and_members_get_no_admin_or_horizon_route_names(): void
    {
        foreach ([null, User::factory()->create()] as $viewer) {
            $response = $viewer ? $this->actingAs($viewer)->get('/schedule') : $this->get('/schedule');
            $html = $response->assertOk()->getContent();
            $routes = array_keys($response->viewData('page')['props']['ziggy']['routes']);

            $this->assertStringNotContainsString('"admin.dashboard"', $html);
            $this->assertStringNotContainsString('"horizon.', $html);
            $this->assertNotContains('admin.dashboard', $routes);
            $this->assertContains('anime.show', $routes);
            $this->assertStringContainsString('"anime.show"', $html);
        }
    }

    public function test_admins_get_every_route_name(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get('/schedule');

        $this->assertStringContainsString('"admin.dashboard"', $response->assertOk()->getContent());
        $this->assertContains('admin.dashboard', array_keys($response->viewData('page')['props']['ziggy']['routes']));
    }

    public function test_an_admin_signing_in_to_an_admin_page_gets_a_full_page_load(): void
    {
        $admin = User::factory()->admin()->create(['password' => bcrypt('a-long-test-password-1')]);

        $this->post('/login', ['email' => $admin->email, 'password' => 'a-long-test-password-1', 'redirect' => '/admin/blog'], $this->inertiaHeaders())
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', '/admin/blog');
    }

    public function test_other_sign_ins_stay_inertia_redirects(): void
    {
        $admin = User::factory()->admin()->create(['password' => bcrypt('a-long-test-password-1')]);
        $member = User::factory()->create(['password' => bcrypt('a-long-test-password-1')]);

        $this->post('/login', ['email' => $admin->email, 'password' => 'a-long-test-password-1'], $this->inertiaHeaders())
            ->assertRedirect(route('home'));
        $this->post('/logout', [], $this->inertiaHeaders());

        $this->post('/login', ['email' => $member->email, 'password' => 'a-long-test-password-1', 'redirect' => '/admin/blog'], $this->inertiaHeaders())
            ->assertRedirect('/admin/blog');
    }

    public function test_pages_preconnect_to_the_anilist_cdn(): void
    {
        $this->get('/schedule')->assertOk()
            ->assertSee('<link rel="preconnect" href="https://s4.anilist.co">', false);
    }

    /** Card 6685: the printed list leaves out what only route().current() needs. */
    public function test_the_printed_route_list_has_only_what_our_pages_use(): void
    {
        // It prints the whole list once a process; here an earlier test may have had it.
        BladeRouteGenerator::$generated = false;
        $html = $this->get('/login')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/const Ziggy=(\{.*?\});<\/script>/s', (string) $html, $m));
        $ziggy = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['uri' => 'anime/{anime}', 'bindings' => ['anime' => 'slug']], $ziggy['routes']['anime.show']);
        $this->assertSame(url('/'), $ziggy['url']);
        foreach (File::allFiles(resource_path('js')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/route\(\)\s*\.\s*current\(/', $file->getContents(), $file->getRelativePathname());
        }
    }
}
