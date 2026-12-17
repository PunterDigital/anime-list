<?php

namespace Tests\Feature;

use Tests\TestCase;

class GoogleTagTest extends TestCase
{
    private const TAG = 'https://www.googletagmanager.com/gtag/js?id=';

    public function test_the_page_names_the_analytics_tag_without_downloading_it(): void
    {
        $this->get('/')
            ->assertOk()
            // lib/googleTag.ts reads this once the page can be used (card 6403).
            ->assertSee('<meta name="google-tag-src" content="'.self::TAG.'G-4K6RNYTM27">', false)
            ->assertSee("gtag('config','G-4K6RNYTM27');", false)
            ->assertDontSee('src="'.self::TAG, false);
    }

    public function test_google_ads_is_off(): void
    {
        $response = $this->get('/')->assertOk()->assertDontSee('AW-', false);

        $connectSrc = $this->connectSrc($response->headers->get('Content-Security-Policy'));
        $this->assertNotContains('https://www.google.com', $connectSrc);
        $this->assertNotContains('https://ad.doubleclick.net', $connectSrc);
    }

    public function test_setting_the_ads_id_again_brings_the_tag_and_its_csp_hosts_back(): void
    {
        config(['analytics.ads_id' => 'AW-18128258525']);

        $response = $this->get('/')
            ->assertOk()
            ->assertSee("gtag('config','G-4K6RNYTM27');gtag('config','AW-18128258525');", false);

        $connectSrc = $this->connectSrc($response->headers->get('Content-Security-Policy'));
        $this->assertContains('https://www.google.com', $connectSrc);
        $this->assertContains('https://ad.doubleclick.net', $connectSrc);
    }

    public function test_the_google_tag_is_omitted_without_an_id(): void
    {
        config(['analytics.ga_id' => '']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('googletagmanager.com/gtag', false)
            ->assertDontSee('gtag(', false);
    }

    /** @return list<string> */
    private function connectSrc(?string $csp): array
    {
        $this->assertSame(1, preg_match('/connect-src ([^;]+);/', (string) $csp, $match));

        return explode(' ', $match[1]);
    }
}
