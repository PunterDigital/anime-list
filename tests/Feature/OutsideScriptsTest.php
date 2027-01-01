<?php

namespace Tests\Feature;

use App\Http\Middleware\OwnDocument;
use App\Models\User;
use App\Services\FeatureFlagService;
use App\Support\OutsideScripts;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Card 7164: no Google tag and no ads on pages with passwords, tokens or other people's details. */
class OutsideScriptsTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function privatePages(): array
    {
        return array_combine(
            $pages = ['/login', '/register', '/forgot-password', '/reset-password/token', '/settings', '/admin', '/admin/users'],
            array_map(fn (string $page) => [$page], $pages),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['adsense.slot' => '1234567890']);
        app(FeatureFlagService::class)->setGlobalStatus('ads', 'everyone');
    }

    #[DataProvider('privatePages')]
    public function test_a_private_page_has_no_outside_scripts(string $path): void
    {
        $this->signInFor($path);

        $response = $this->get($path)->assertOk()
            ->assertDontSee('googletagmanager.com', false)
            ->assertDontSee('adsbygoogle.js', false)
            ->assertDontSee('name="outside-scripts"', false);

        $this->assertDoesNotMatchRegularExpression('/google|doubleclick/', $response->headers->get('Content-Security-Policy'));
    }

    public function test_a_public_page_has_them(): void
    {
        $this->get('/top')->assertOk()
            ->assertSee('googletagmanager.com', false)
            ->assertSee('adsbygoogle.js', false)
            ->assertSee('name="outside-scripts"', false);
    }

    /** Every page in Pages/ that asks for a password is on the list. */
    public function test_no_page_with_a_password_field_is_forgotten(): void
    {
        foreach (glob(resource_path('js/Pages/*.vue')) as $file) {
            if (preg_match('/<AppPassword|type="password"/', file_get_contents($file))) {
                $this->assertFalse(OutsideScripts::allowedOn(basename($file, '.vue')), $file);
            }
        }
    }

    public function test_a_visit_to_the_other_kind_of_page_is_a_full_page_load(): void
    {
        $this->visit('/login', from: 'public')->assertHeader(OwnDocument::HEADER, url('/login'));
        $this->visit('/top', from: 'private')->assertHeader(OwnDocument::HEADER, url('/top'));

        $this->visit('/login', from: 'private')->assertOk()->assertHeaderMissing(OwnDocument::HEADER);
        $this->visit('/top', from: 'public')->assertOk()->assertHeaderMissing(OwnDocument::HEADER);
    }

    public function test_it_keeps_the_message_for_the_page_that_loads(): void
    {
        $this->withSession(['message' => 'Saved.', '_flash' => ['new' => ['message'], 'old' => []]]);

        $this->visit('/top', from: 'private')->assertHeader(OwnDocument::HEADER);
        $this->get('/top')->assertInertia(fn ($page) => $page->where('flash.message', 'Saved.'));
    }

    public function test_without_any_outside_script_visits_stay_as_they_are(): void
    {
        config(['analytics.ga_id' => '', 'adsense.slot' => null]);

        $this->visit('/login', from: 'public')->assertOk()->assertHeaderMissing(OwnDocument::HEADER);
        $this->visit('/top', from: 'private')->assertOk()->assertHeaderMissing(OwnDocument::HEADER);
    }

    public function test_the_page_that_connects_an_app_is_always_loaded_in_full(): void
    {
        $this->actingAs(User::factory()->create());

        $this->visit('/extension/connect?state=x', from: 'private')
            ->assertHeader(OwnDocument::HEADER, url('/extension/connect?state=x'));
    }

    private function signInFor(string $path): void
    {
        if (str_starts_with($path, '/admin') || $path === '/settings') {
            $this->actingAs(User::factory()->create(['is_admin' => true]));
        }
    }

    private function visit(string $path, string $from): TestResponse
    {
        $version = $this->get('/top')->viewData('page')['version'];

        return $this->get($path, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version]
            + ($from === 'public' ? [OutsideScripts::HEADER => '1'] : []));
    }
}
