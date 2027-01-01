<?php

namespace Tests\Feature;

use App\Http\Controllers\AnimeController;
use App\Services\AniListClient;
use App\Support\ClientNetwork;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card 5703: Cloudflare's edges are trusted proxies (config/trustedproxy.php),
 * so $request->ip() is the visitor behind them; nobody else can set it.
 */
class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/client', fn (Request $request) => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
        ]);
    }

    public function test_a_request_from_cloudflare_gets_the_visitors_address_and_scheme(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '162.158.10.20'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.5', 'X-Forwarded-Proto' => 'https'])
            ->getJson('/_test/client')
            ->assertExactJson(['ip' => '203.0.113.5', 'secure' => true]);

        $this->withServerVariables(['REMOTE_ADDR' => '2606:4700::1'])
            ->withHeaders(['X-Forwarded-For' => '2001:db8::7'])
            ->getJson('/_test/client')
            ->assertJson(['ip' => '2001:db8::7']);
    }

    public function test_an_address_the_visitor_put_in_front_of_cloudflares_is_skipped(): void
    {
        // Cloudflare appends the real client to whatever X-Forwarded-For the visitor sent.
        $this->withServerVariables(['REMOTE_ADDR' => '172.64.1.2'])
            ->withHeaders(['X-Forwarded-For' => '10.0.0.1, 203.0.113.5'])
            ->getJson('/_test/client')
            ->assertJson(['ip' => '203.0.113.5']);
    }

    /** Card 8379: Cloudflare names the visitor in a header of its own. */
    #[DataProvider('forwardedLists')]
    public function test_the_address_cloudflare_names_counts_whatever_the_list_says(string $list): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '162.158.10.20'])
            ->withHeaders(['X-Forwarded-For' => $list, 'CF-Connecting-IP' => '203.0.113.5'])
            ->getJson('/_test/client')
            ->assertJson(['ip' => '203.0.113.5']);
    }

    public static function forwardedLists(): array
    {
        return [
            'the visitor alone' => ['203.0.113.5'],
            'two addresses' => ['198.51.100.99, 203.0.113.5'],
            'one of Cloudflare\'s own' => ['198.51.100.99, 2a06:98c0:3600::103'],
            'not an address' => ['nonsense'],
        ];
    }

    public function test_without_that_header_the_entry_cloudflare_added_counts(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '162.158.10.20'])
            ->withHeaders(['X-Forwarded-For' => '198.51.100.99, 2a06:98c0:3600::103'])
            ->getJson('/_test/client')
            ->assertJson(['ip' => '2a06:98c0:3600::103']);
    }

    public function test_the_cloudflare_header_from_anyone_else_is_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeaders(['CF-Connecting-IP' => '203.0.113.5', 'X-Forwarded-For' => '203.0.113.6'])
            ->getJson('/_test/client')
            ->assertJson(['ip' => '198.51.100.7']);
    }

    public function test_limits_count_an_ipv6_network_as_one_visitor(): void
    {
        $this->assertSame('2001:db8:1:2::/64', ClientNetwork::of('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame('2001:db8:1:2::/64', ClientNetwork::of('2001:0DB8:0001:0002::1'));
        $this->assertSame('2001:db8:1:3::/64', ClientNetwork::of('2001:db8:1:3::1'));
        $this->assertSame('192.0.2.1', ClientNetwork::of('::ffff:192.0.2.1'));
        $this->assertSame('192.0.2.1', ClientNetwork::of('192.0.2.1'));
        $this->assertSame('', ClientNetwork::of(null));

        $signIn = fn (string $address, int $try) => $this->withServerVariables(['REMOTE_ADDR' => $address])
            ->postJson('/login', ['email' => "nobody{$try}@example.com", 'password' => 'not-the-password']);

        for ($i = 1; $i <= 5; $i++) {
            $signIn("2001:db8:1:2::{$i}", $i)->assertUnprocessable();
        }

        $signIn('2001:db8:1:2:ffff::1', 6)->assertTooManyRequests();
        $signIn('2001:db8:1:3::1', 7)->assertUnprocessable();
    }

    public function test_any_other_address_ignores_forwarded_headers(): void
    {
        foreach (['198.51.100.9', '127.0.0.1', '2001:db8::1'] as $remote) {
            $this->withServerVariables(['REMOTE_ADDR' => $remote])
                ->withHeaders(['X-Forwarded-For' => '203.0.113.5', 'X-Forwarded-Proto' => 'https'])
                ->getJson('/_test/client')
                ->assertExactJson(['ip' => $remote, 'secure' => false]);
        }
    }

    public function test_visitors_behind_one_cloudflare_edge_get_their_own_anilist_fetch_limit(): void
    {
        $client = Mockery::mock(AniListClient::class);
        $client->shouldReceive('interactive')->andReturnSelf();
        $client->shouldReceive('query')->andReturn(['Media' => null]);
        $this->instance(AniListClient::class, $client);

        $edge = ['REMOTE_ADDR' => '162.158.10.20'];

        for ($i = 1; $i <= AnimeController::ANILIST_FETCHES_PER_IP; $i++) {
            $this->withServerVariables($edge)->withHeaders(['X-Forwarded-For' => '203.0.113.5'])
                ->get(route('anime.show.anilist', ['anilistId' => 910000 + $i]))
                ->assertNotFound();
        }

        $this->withServerVariables($edge)->withHeaders(['X-Forwarded-For' => '203.0.113.5'])
            ->get(route('anime.show.anilist', ['anilistId' => 910099]))
            ->assertRedirect(route('home'));

        // Another visitor on the same edge isn't limited by the first one.
        $this->withServerVariables($edge)->withHeaders(['X-Forwarded-For' => '203.0.113.6'])
            ->get(route('anime.show.anilist', ['anilistId' => 910100]))
            ->assertNotFound();
    }
}
