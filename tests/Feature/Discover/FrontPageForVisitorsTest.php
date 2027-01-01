<?php

namespace Tests\Feature\Discover;

use App\Models\Anime;
use App\Models\User;
use App\Services\FeatureFlagService;
use Tests\TestCase;

/** The front page for visitors, with the text of /welcome on it (card 8607). */
class FrontPageForVisitorsTest extends TestCase
{
    private FeatureFlagService $flags;

    protected function setUp(): void
    {
        parent::setUp();

        $this->flags = app(FeatureFlagService::class);
        $this->flags->setGlobalStatus('landing-page', 'everyone');
        Anime::factory()->count(2)->create();
        Anime::factory()->create(['is_adult' => true]);
    }

    public function test_switched_off_both_pages_stay_as_they_were(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->component('DiscoverPage')->missing('forVisitors'));
        $this->get('/welcome')->assertInertia(fn ($page) => $page->component('WelcomePage')->where('totalAnime', 2));
    }

    public function test_switched_on_visitors_get_it_and_welcome_leads_there(): void
    {
        $this->flags->setGlobalStatus('one-front-page', 'everyone');

        $this->get('/')->assertInertia(fn ($page) => $page
            ->component('DiscoverPage')
            ->where('forVisitors', true)
            ->has('trending')
            ->has('moods')
            ->where('moreLikeIt', null)
            ->where('pickedForYou', null));
        $this->get('/welcome')->assertStatus(301)->assertRedirect('/');
    }

    public function test_signed_in_people_keep_their_own(): void
    {
        $this->flags->setGlobalStatus('one-front-page', 'everyone');

        $this->actingAs(User::factory()->create())->get('/')
            ->assertInertia(fn ($page) => $page->component('DiscoverPage')->missing('forVisitors'));
    }

    public function test_someone_with_the_switch_for_themselves_sees_it_at_welcome(): void
    {
        $user = User::factory()->create();
        $this->flags->activateForUser('one-front-page', $user);

        $this->get('/welcome')->assertInertia(fn ($page) => $page->component('WelcomePage'));
        $this->actingAs($user)->get('/welcome')
            ->assertInertia(fn ($page) => $page->component('DiscoverPage')->where('forVisitors', true));
        $this->get('/')->assertInertia(fn ($page) => $page->missing('forVisitors'));
    }
}
