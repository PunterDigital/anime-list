<?php

namespace Tests\Feature;

use App\Mail\AccountDeletionScheduled;
use App\Mail\AddressHasAccount;
use App\Mail\ApiTokensEnding;
use App\Mail\ConfirmEmailAddress;
use App\Mail\ContactMessageReceived;
use App\Mail\EmailChangeStarted;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Every email in the site's look (card 9112), as it goes out: built, and kept by the `array` mailer. */
class MailLookTest extends TestCase
{
    private const TYPED = '[x](https://evil.example/a) # Big **b** <a href="https://evil.example/b">y</a> https://evil.example/c';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://site.example']);
    }

    /** @return array<string, array{string, string}> */
    public static function emails(): array
    {
        return [
            'password reset' => [ResetPassword::class, 'This password reset link will expire in 60 minutes.'],
            'account deleted' => [AccountDeletionScheduled::class, 'We have closed your AniTrack account (sam_01).'],
            'address has an account' => [AddressHasAccount::class, 'Nothing about your account changed.'],
            'API tokens ending' => [ApiTokensEnding::class, 'In the Chrome extension, sign out and sign in again.'],
            'confirm an address' => [ConfirmEmailAddress::class, 'Someone used this address for the AniTrack account sam_01.'],
            'address is changing' => [EmailChangeStarted::class, 'wants to change its email address to new@example.com.'],
            'contact form' => [ContactMessageReceived::class, 'Hello there'],
        ];
    }

    #[DataProvider('emails')]
    public function test_it_has_the_sites_look_and_a_text_version(string $class, string $sentence): void
    {
        $email = $this->sent($class);
        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        // The card, the mark and the name as text, for when pictures are blocked.
        $this->assertMatchesRegularExpression('/<td class="content-cell"[^>]*background-color: #101828|<table class="card"[^>]*background-color: #101828/', $html);
        $this->assertMatchesRegularExpression('#<td class="name"[^>]*><a href="https://site\.example"[^>]*>\s*AniTrack\s*</a>#', $html);
        $this->assertStringContainsString($sentence, $this->words($html));

        // One picture, our own, and nothing else to load.
        preg_match_all('/<img[^>]+src="([^"]+)"/', $html, $pictures);
        $this->assertSame(['https://site.example/icons/shiori-96.jpg'], $pictures[1]);
        $this->assertFileExists(public_path('icons/shiori-96.jpg'));
        $this->assertDoesNotMatchRegularExpression('/<(link|script|iframe)|@import|@font-face|url\(/i', $html);
        $this->assertStringNotContainsString('laravel.com', $html);

        $this->assertStringContainsString($sentence, $this->words($text));
        $this->assertStringContainsString('AniTrack: https://site.example', $text);
        $this->assertDoesNotMatchRegularExpression('#</?[a-z]+[ >]#', $text);
    }

    public function test_every_email_is_tested_here(): void
    {
        $classes = array_map(fn (string $file) => 'App\\Mail\\'.basename($file, '.php'), glob(app_path('Mail/*.php')) ?: []);

        $this->assertEqualsCanonicalizing([ResetPassword::class, ...$classes], array_column(self::emails(), 0));
    }

    public function test_typed_text_stays_text(): void
    {
        foreach (array_column(self::emails(), 0) as $class) {
            $html = (string) $this->sent($class, typed: self::TYPED)->getHtmlBody();

            $this->assertDoesNotMatchRegularExpression('/<(a|img)[^>]+evil\.example/', $html, $class);
            $this->assertSame(1, substr_count($html, '<h1'), $class);
            // These two hold nothing that someone typed.
            if (! in_array($class, [ResetPassword::class, AddressHasAccount::class], true)) {
                $this->assertStringContainsString('[x](https://evil.example/a) # Big **b** <a href=', $this->words($html), $class);
            }
        }
    }

    /** As AniTrack names are: an underscore is no markup. */
    public function test_a_username_is_shown_as_it_is(): void
    {
        foreach ([ConfirmEmailAddress::class, AccountDeletionScheduled::class, EmailChangeStarted::class] as $class) {
            $this->assertStringContainsString('__sam__', $this->words((string) $this->sent($class, typed: '__sam__')->getHtmlBody()));
        }
    }

    private function sent(string $class, ?string $typed = null): Email
    {
        if ($class === ResetPassword::class) {
            User::factory()->create(['email' => 'sam@example.com', 'username' => 'sam_01', 'name' => $typed ?? 'Sam'])->notify(new ResetPassword('abc'));
        } else {
            Mail::to('sam@example.com')->sendNow($this->mailable($class, $typed));
        }

        $message = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);

        return $message;
    }

    private function mailable(string $class, ?string $typed): Mailable
    {
        $name = $typed ?? 'sam_01';
        $token = ['id' => 1, 'name' => $typed ?? 'My script', 'ends_on' => 'January 15, 2027', 'extension' => false];

        return match ($class) {
            AccountDeletionScheduled::class => new AccountDeletionScheduled($name, 'January 8, 2027', 'https://site.example/login'),
            AddressHasAccount::class => new AddressHasAccount('https://site.example/login', 'https://site.example/contact'),
            ApiTokensEnding::class => new ApiTokensEnding([$token, ['name' => 'Chrome Extension', 'extension' => true] + $token], 'https://site.example/settings'),
            ConfirmEmailAddress::class => new ConfirmEmailAddress($name, 'https://site.example/verify-email/1/x?a=1&b=2'),
            EmailChangeStarted::class => new EmailChangeStarted($name, $typed ?? 'new@example.com', 'https://site.example/settings'),
            ContactMessageReceived::class => new ContactMessageReceived(ContactMessage::create([
                'name' => $typed ?? 'Sam', 'email' => 'sam@example.com', 'subject' => $typed ?? 'Hi', 'message' => $typed ?? 'Hello there',
            ])),
        };
    }

    /** What a reader sees, on one line. */
    private function words(string $body): string
    {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($body), ENT_QUOTES)));
    }
}
