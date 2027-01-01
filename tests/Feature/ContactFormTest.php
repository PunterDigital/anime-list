<?php

namespace Tests\Feature;

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\FeatureFlagService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    protected function setUp(): void
    {
        parent::setUp();

        app(FeatureFlagService::class)->setGlobalStatus('company-pages', 'everyone');

        config([
            'turnstile.site_key' => 'site-key-for-tests',
            'turnstile.secret_key' => 'secret-key-for-tests',
            'contact.to' => 'inbox@example.test',
        ]);

        Mail::fake();
        Http::preventStrayRequests();
    }

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayaka',
            'email' => 'ayaka@example.test',
            'subject' => 'Feature idea',
            'message' => 'It would be great to have custom list tags.',
        ], $overrides);
    }

    private function fakeTurnstile(bool $success): void
    {
        Http::fake([self::VERIFY_URL => Http::response(['success' => $success])]);
    }

    public function test_guests_see_the_captcha_and_signed_in_users_do_not(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('ContactPage')
                ->where('requiresCaptcha', true)
                ->where('turnstileSiteKey', 'site-key-for-tests')
                ->where('prefill.name', '')
            );

        $user = User::factory()->create(['name' => 'Ren', 'email' => 'ren@example.test']);

        $this->actingAs($user)
            ->get('/contact')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('requiresCaptcha', false)
                ->where('turnstileSiteKey', null)
                ->where('prefill.name', 'Ren')
                ->where('prefill.email', 'ren@example.test')
            );
    }

    public function test_site_key_is_withheld_when_turnstile_is_not_configured(): void
    {
        config(['turnstile.secret_key' => '']);

        $this->get('/contact')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('requiresCaptcha', true)
                ->where('turnstileSiteKey', null)
            );
    }

    /** Cards 7134 and 7763. */
    #[DataProvider('keysThatCheckNothing')]
    public function test_the_form_is_closed_for_guests_in_production_without_real_keys(string $site, string $secret): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class); // only skipped by itself in "testing"
        config(['turnstile.site_key' => $site, 'turnstile.secret_key' => $secret]);
        Log::shouldReceive('error')->once()->with(Mockery::pattern('/Turnstile keys/'));

        $this->get('/contact')->assertInertia(fn ($page) => $page->where('turnstileSiteKey', null));

        $this->from('/contact')
            ->post('/contact', $this->payload(['turnstile_token' => 'any-token']))
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(['turnstile_token' => 'The contact form is closed for signed-out visitors right now. Please sign in to send a message.']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    /** @return array<string, array{string, string}> */
    public static function keysThatCheckNothing(): array
    {
        return [
            'none' => ['', ''],
            'the test pair that always passes' => ['1x00000000000000000000AA', '1x0000000000000000000000000000000AA'],
            'a real site key with a test secret' => ['0x4AAAAAAAexample', '1x0000000000000000000000000000000AA'],
            'a test site key with a real secret' => ['3x00000000000000000000FF', '0x4AAAAAAAexample-secret'],
        ];
    }

    public function test_the_test_keys_work_outside_production(): void
    {
        config(['turnstile.site_key' => '1x00000000000000000000AA', 'turnstile.secret_key' => '1x0000000000000000000000000000000AA']);

        $this->get('/contact')->assertInertia(fn ($page) => $page->where('turnstileSiteKey', '1x00000000000000000000AA'));
    }

    public function test_no_keys_are_built_in(): void
    {
        $this->assertStringNotContainsString('1x0', file_get_contents(config_path('turnstile.php')));
    }

    public function test_guest_submission_without_a_captcha_token_is_rejected(): void
    {
        $this->from('/contact')
            ->post('/contact', $this->payload())
            ->assertRedirect('/contact')
            ->assertSessionHasErrors('turnstile_token');

        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_guest_submission_with_a_rejected_captcha_token_is_refused(): void
    {
        $this->fakeTurnstile(false);

        $this->from('/contact')
            ->post('/contact', $this->payload(['turnstile_token' => 'bad-token']))
            ->assertRedirect('/contact')
            ->assertSessionHasErrors('turnstile_token');

        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_guest_submission_with_a_valid_captcha_token_is_stored_and_emailed(): void
    {
        $this->fakeTurnstile(true);

        $this->post('/contact', $this->payload(['turnstile_token' => 'good-token']))
            ->assertRedirect('/contact')
            ->assertSessionHas('status', 'success');

        Http::assertSent(fn ($request) => $request->url() === self::VERIFY_URL
            && $request['secret'] === 'secret-key-for-tests'
            && $request['response'] === 'good-token');

        $this->assertDatabaseHas('contact_messages', [
            'user_id' => null,
            'name' => 'Ayaka',
            'email' => 'ayaka@example.test',
            'subject' => 'Feature idea',
        ]);

        Mail::assertQueued(ContactMessageReceived::class, function (ContactMessageReceived $mail) {
            return $mail->hasTo('inbox@example.test')
                && $mail->hasReplyTo('ayaka@example.test')
                && $mail->contactMessage->subject === 'Feature idea';
        });
    }

    /** Card 7171. */
    public function test_the_email_shows_what_was_typed_as_plain_text(): void
    {
        $message = ContactMessage::create([
            'name' => '[Support](https://spam.example/name)',
            'email' => 'ayaka@example.test',
            'subject' => '**Bold** ![x](https://spam.example/x.png)',
            'message' => "Hello,\r\n\r\n# A heading\n\n[Sign in here](https://spam.example/a)\n\n<https://spam.example/b>\n\n    code\n\n</div><a href=\"https://spam.example/c\">c</a>",
        ]);
        $mail = new ContactMessageReceived($message);

        $html = $mail->render();
        $this->assertStringContainsString('[Sign in here](https://spam.example/a)', $html);
        $this->assertStringContainsString('# A heading', $html);
        $this->assertStringContainsString('[Support](https://spam.example/name)', $html);
        $this->assertStringContainsString('**Bold**', $html);
        $this->assertDoesNotMatchRegularExpression('/<(a|img)[^>]+spam\.example/', $html);
        $this->assertStringNotContainsString('<pre', $html);

        $mail->assertSeeInText('[Sign in here](https://spam.example/a)');
        $mail->assertDontSeeInText('<br');
    }

    public function test_signed_in_users_skip_the_captcha_entirely(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/contact', $this->payload())
            ->assertRedirect('/contact')
            ->assertSessionHas('status', 'success');

        Http::assertNothingSent();

        $this->assertDatabaseHas('contact_messages', [
            'user_id' => $user->id,
            'subject' => 'Feature idea',
        ]);

        Mail::assertQueued(ContactMessageReceived::class);
    }

    public function test_honeypot_submissions_look_successful_but_are_dropped(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/contact', $this->payload(['website' => 'https://spam.example']))
            ->assertRedirect('/contact')
            ->assertSessionHas('status', 'success');

        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_message_fields_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/contact')
            ->post('/contact', [
                'name' => '',
                'email' => 'not-an-email',
                'subject' => '',
                'message' => 'short',
            ])
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(['name', 'email', 'subject', 'message']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_messages_are_stored_without_email_when_no_recipient_is_configured(): void
    {
        config(['contact.to' => null]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/contact', $this->payload())
            ->assertSessionHas('status', 'success');

        $this->assertSame(1, ContactMessage::count());
        Mail::assertNothingOutgoing();
    }

    public function test_the_form_is_unreachable_while_the_flag_is_off(): void
    {
        app(FeatureFlagService::class)->setGlobalStatus('company-pages', 'nobody');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/contact', $this->payload())
            ->assertNotFound();

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_submissions_are_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post('/contact', $this->payload())->assertRedirect('/contact');
        }

        $this->actingAs($user)->post('/contact', $this->payload())->assertSessionHasErrors('throttle');
    }
}
