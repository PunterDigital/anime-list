<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\Options;
use Sentry\Serializer\PayloadSerializer;
use Sentry\State\HubInterface;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/**
 * What reaches Sentry (card 7114): the real SDK with the app's own config, and a transport
 * that keeps the events instead of sending them. Events hold the source lines around an error,
 * this file's too: the secrets are written in two parts, so only a real leak matches.
 */
class SentryScrubberTest extends TestCase
{
    /** @var list<Event> */
    private array $sent = [];

    /** The SDK only hooks into requests when it has a DSN while the app starts. */
    public function createApplication(): Application
    {
        $settings = ['SENTRY_LARAVEL_DSN' => 'https://key@sentry.invalid/1', 'SENTRY_TRACES_SAMPLE_RATE' => '1'];
        $before = array_map(fn (string $name) => [$_ENV[$name] ?? null, $_SERVER[$name] ?? null], array_combine(array_keys($settings), array_keys($settings)));

        foreach ($settings as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        try {
            $app = parent::createApplication();
        } finally {
            foreach ($before as $name => [$env, $server]) {
                $_ENV[$name] = $env ?? '';
                $_SERVER[$name] = $server ?? '';
            }
        }

        // The app's own client, options and all, with only the transport replaced.
        $hub = $app->make(HubInterface::class);
        // The rate is set here: from the second test on, .env loads over the one above.
        $options = $hub->getClient()->getOptions()->setTracesSampleRate(1.0);
        $hub->bindClient((new ClientBuilder($options))->setTransport($this->transport())->getClient());

        return $app;
    }

    public function test_the_token_and_address_of_a_reset_link_are_not_traced(): void
    {
        $this->get('/reset-password/SECRET-TOKEN?email=sam@example.com', [
            'Referer' => 'https://anitrack.test/reset-password/SECRET-TOKEN?email=sam@example.com',
        ])->assertOk();

        $payload = $this->payload();
        $this->assertStringNotContainsString('SECRET'.'-TOKEN', $payload);
        $this->assertStringNotContainsString('sam'.'@example.com', $payload);
        $this->assertStringContainsString('/reset-password/{token}', $payload);
    }

    public function test_an_error_does_not_send_the_form_the_query_string_or_the_cookies(): void
    {
        Route::middleware('web')->post('/sentry-test', function (): void {
            (fn (string $password) => throw new RuntimeException('Failed at /reset-password/SECRET'.'-TOKEN'))(request('password'));
        });

        $this->withUnencryptedCookie('plain', 'COOKIE'.'-VALUE')
            ->withToken('BEARER'.'-VALUE')
            ->post('/sentry-test?q=QUERY'.'-VALUE', ['password' => 'PASSWORD'.'-VALUE', 'message' => 'MESSAGE'.'-VALUE'], ['User-Agent' => 'Test browser'])
            ->assertServerError();

        $payload = $this->payload();
        foreach (['PASSWORD'.'-VALUE', 'MESSAGE'.'-VALUE', 'QUERY'.'-VALUE', 'COOKIE'.'-VALUE', 'BEARER'.'-VALUE', 'SECRET'.'-TOKEN'] as $secret) {
            $this->assertStringNotContainsString($secret, $payload);
        }

        // Still enough to find the bug with.
        foreach (['Failed at /reset-password/{token}', '/sentry-test', 'Test browser', 'SentryScrubberTest.php'] as $useful) {
            $this->assertStringContainsString($useful, $payload);
        }
    }

    public function test_a_failed_query_is_sent_without_its_values(): void
    {
        Route::get('/sentry-test', fn () => DB::select('select * from no_such_table where email = ?', ['sam'.'@example.com']));

        $this->get('/sentry-test')->assertServerError();

        $payload = $this->payload();
        $this->assertStringNotContainsString('sam'.'@example.com', $payload);
        $this->assertStringContainsString('select * from no_such_table where email = ?', $payload);
    }

    public function test_a_duplicate_value_in_the_databases_own_error_is_not_sent(): void
    {
        $database = new \PDOException("Duplicate entry 'sam"."@example.com' for key 'users_email_unique'");
        $database->errorInfo = ['23000', 1062, $database->getMessage()];
        report(new QueryException('mysql', 'insert into users (email) values (?)', ['sam'.'@example.com'], $database));

        $payload = $this->payload();
        $this->assertStringNotContainsString('sam'.'@example.com', $payload);
        $this->assertStringContainsString('SQLSTATE[23000] (1062), SQL: insert into users (email) values (?)', $payload);
    }

    public function test_the_query_string_of_a_call_to_another_site_is_not_sent(): void
    {
        Http::fake();
        Route::get('/sentry-test', function (): void {
            Http::get('https://other.example/path?key=OUTGOING'.'-VALUE');
            throw new RuntimeException('After the call');
        });

        $this->get('/sentry-test')->assertServerError();

        $payload = $this->payload();
        $this->assertStringNotContainsString('OUTGOING'.'-VALUE', $payload);
        $this->assertStringContainsString('https://other.example/path', $payload);
    }

    public function test_the_person_is_not_sent(): void
    {
        $user = User::factory()->create(['email' => 'sam'.'@example.com', 'name' => 'Sam Example']);

        $this->actingAs($user)->get('/settings')->assertOk();

        $this->assertStringNotContainsString('sam'.'@example.com', $this->payload());
    }

    private function payload(): string
    {
        $this->assertNotEmpty($this->sent, 'Nothing was sent to Sentry.');
        $serializer = new PayloadSerializer(new Options(['dsn' => 'https://key@sentry.invalid/1']));

        return stripslashes(implode("\n", array_map($serializer->serialize(...), $this->sent)));
    }

    private function transport(): TransportInterface
    {
        return new class(function (Event $event): void {
            $this->sent[] = $event;
        }) implements TransportInterface
        {

            public function __construct(private \Closure $keep) {}

            public function send(Event $event): Result
            {
                ($this->keep)($event);

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };
    }
}
