<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Card 7158: only our own names, so no page or feed is built with somebody else's. */
class SiteHostsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://anitrack.test']);
    }

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    /** The middleware does nothing in unit tests, so its list is set here. */
    private function trust(): void
    {
        Request::setTrustedHosts(app(TrustHosts::class)->hosts());
    }

    #[DataProvider('ourNames')]
    public function test_our_own_names_work(string $host): void
    {
        $this->app['env'] = 'production';
        $this->trust();

        $this->get("https://{$host}/sitemap.xml")->assertOk()->assertSee("https://{$host}/", false);
    }

    /** @return array<string, array{string}> */
    public static function ourNames(): array
    {
        return ['the site' => ['anitrack.test'], 'with www' => ['www.anitrack.test']];
    }

    #[DataProvider('otherNames')]
    public function test_other_names_get_no_page(string $host): void
    {
        $this->app['env'] = 'production';
        $this->trust();

        foreach (['/', '/sitemap.xml', '/blog/feed.xml', '/no-such-page', '/api/v1/user'] as $path) {
            $content = $this->get("https://{$host}{$path}")->assertStatus(400)->getContent();

            $this->assertSame('This site has another address.', $content, $path);
        }
    }

    /** @return array<string, array{string}> */
    public static function otherNames(): array
    {
        return [
            'another site' => ['other.example'],
            'our name inside another' => ['anitrack.test.other.example'],
            'our name at the end' => ['notanitrack.test'],
            'a name below ours' => ['admin.anitrack.test'],
            'this machine, on the live site' => ['localhost'],
        ];
    }

    public function test_local_names_work_outside_production(): void
    {
        $this->trust();

        $this->get('http://localhost/sitemap.xml')->assertOk();
        $this->get('http://127.0.0.1/sitemap.xml')->assertOk();
    }

    #[DataProvider('wrongAddresses')]
    public function test_the_live_site_answers_whatever_app_url_says(?string $appUrl): void
    {
        config(['app.url' => $appUrl]);
        $this->app['env'] = 'production';
        $this->trust();

        foreach (['anitrack.app', 'www.anitrack.app'] as $host) {
            $this->get("https://{$host}/sitemap.xml")->assertOk()->assertSee('anitrack.app/', false);
        }

        $this->get('https://other.example/sitemap.xml')->assertStatus(400);
    }

    /** @return array<string, array{?string}> */
    public static function wrongAddresses(): array
    {
        return [
            'another name' => ['https://anitrack.test'],
            "Laravel's default" => ['http://localhost'],
            'no scheme' => ['anitrack.test'],
            'empty' => [''],
            'missing' => [null],
        ];
    }

    public function test_the_servers_own_check_may_use_any_address(): void
    {
        $this->app['env'] = 'production';
        $this->app->instance('request', Request::create('http://203.0.113.5/up'));
        $this->trust();

        $this->get('http://203.0.113.5/up')->assertOk()->assertDontSee('203.0.113.5');
    }
}
