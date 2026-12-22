<?php

namespace Tests\Feature;

use App\Http\Middleware\ClearStoredPages;
use Tests\TestCase;

/**
 * Card 6475: each browser drops the pages Cloudflare told it to keep, once.
 */
class ClearStoredPagesTest extends TestCase
{
    public function test_the_first_response_clears_the_browser_cache_and_marks_it_done(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('Clear-Site-Data', '"cache"')
            ->assertPlainCookie(ClearStoredPages::COOKIE, '1');
    }

    public function test_a_marked_browser_keeps_its_cache(): void
    {
        $this->withUnencryptedCookie(ClearStoredPages::COOKIE, '1')
            ->get('/')
            ->assertOk()
            ->assertHeaderMissing('Clear-Site-Data')
            ->assertCookieMissing(ClearStoredPages::COOKIE);
    }

    public function test_an_old_page_following_a_link_clears_it_too(): void
    {
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => 'an-older-build'])
            ->get('/anime')
            ->assertConflict()
            ->assertHeader('Clear-Site-Data', '"cache"');
    }

    public function test_it_stops_once_the_stored_copies_have_run_out(): void
    {
        $this->travelTo(ClearStoredPages::UNTIL);

        $this->get('/')->assertOk()->assertHeaderMissing('Clear-Site-Data');
    }
}
