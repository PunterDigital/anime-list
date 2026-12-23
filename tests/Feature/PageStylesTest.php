<?php

namespace Tests\Feature;

use App\Support\PageStyles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/** Card 6510: the CSS is in the HTML until the browser has the file. */
class PageStylesTest extends TestCase
{
    use RefreshDatabase;

    private const string LINK = '#<link rel="stylesheet" href="[^"]*/build/assets/(app-[\w-]+\.css)"#';

    protected function setUp(): void
    {
        parent::setUp();
        // The real build: Tests\TestCase turns Vite off.
        $this->withVite();
    }

    public function test_a_first_visit_gets_the_css_in_the_html(): void
    {
        $html = $this->get('/top')->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression(self::LINK, $html);
        $this->assertDoesNotMatchRegularExpression('#<link rel="preload" as="style"#', $html);
        $this->assertSame(1, preg_match('#<style data-file="[^"]*/build/assets/(app-[\w-]+\.css)">(.+?)</style>#s', $html, $style));
        $this->assertSame(file_get_contents(public_path("build/assets/{$style[1]}")), $style[2]);
    }

    public function test_a_browser_that_has_the_file_gets_the_link(): void
    {
        preg_match('#<style data-file="[^"]*/(app-[\w-]+\.css)"#', $this->get('/top')->getContent(), $style);

        $html = $this->withUnencryptedCookie(PageStyles::COOKIE, $style[1])->get('/top')->assertOk()->getContent();

        $this->assertStringNotContainsString('<style data-file', $html);
        $this->assertSame(1, preg_match(self::LINK, $html, $link));
        $this->assertSame($style[1], $link[1]);
    }

    public function test_a_browser_with_an_older_file_gets_the_css_again(): void
    {
        $this->withUnencryptedCookie(PageStyles::COOKIE, 'app-Older123.css')->get('/top')
            ->assertOk()
            ->assertSee('<style data-file', false);
    }

    public function test_a_file_that_is_missing_stays_a_link(): void
    {
        $tags = new HtmlString('<link rel="stylesheet" href="/build/assets/app-Missing1.css" />');

        $this->assertSame($tags->toHtml(), PageStyles::firstVisitInline($tags, Request::create('/'))->toHtml());
    }
}
