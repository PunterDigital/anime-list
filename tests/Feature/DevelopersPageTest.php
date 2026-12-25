<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FeatureFlagService;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\TestCase;

class DevelopersPageTest extends TestCase
{
    public function test_guests_get_404_when_flag_is_off(): void
    {
        $this->get('/developers')->assertNotFound();
    }

    public function test_guests_see_the_page_when_flag_is_enabled_globally(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus('public-api', 'everyone');

        $this->get('/developers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('DevelopersPage')
                ->has('apiBaseUrl')
            );
    }

    public function test_authenticated_users_see_the_page_when_flag_is_active_for_them(): void
    {
        $user = User::factory()->create();
        Feature::for($user)->activate('public-api');

        $this->actingAs($user)
            ->get('/developers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('DevelopersPage'));
    }

    public function test_authenticated_users_get_404_without_the_flag(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/developers')
            ->assertNotFound();
    }

    /** Card 7045: a new endpoint has to be described on the page, and an old one can't stay behind there. */
    public function test_the_page_describes_every_endpoint(): void
    {
        $plain = fn (string $method, string $path): string => $method.' '.preg_replace('/\{[^}]+\}/', '{}', $path);

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->map(fn ($route) => $plain($route->methods()[0], substr($route->uri(), strlen('api/v1'))))
            ->sort()->values()->all();

        preg_match_all("/method: '([A-Z]+)',\s+path: '([^']+)'/", file_get_contents(resource_path('js/Pages/DevelopersPage.vue')), $found, PREG_SET_ORDER);
        $described = collect($found)->map(fn (array $m) => $plain($m[1], $m[2]))->sort()->values()->all();

        $this->assertNotEmpty($routes);
        $this->assertSame($routes, $described);
    }
}
