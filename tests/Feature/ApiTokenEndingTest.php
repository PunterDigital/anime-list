<?php

namespace Tests\Feature;

use App\Mail\ApiTokensEnding;
use App\Models\User;
use App\Support\NewApiToken;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use RuntimeException;
use Tests\TestCase;

/** Card 9041. Mail::fake(), or the array mailer of phpunit.xml: nothing is ever sent. */
class ApiTokenEndingTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 12:00:00');
        $this->user = $this->person();
    }

    public function test_one_email_two_weeks_before_the_end(): void
    {
        Mail::fake();
        NewApiToken::make($this->user, 'Work laptop');

        $this->travelTo('2028-02-15 09:00:00');
        $this->announce();
        Mail::assertNothingQueued();

        $this->travelTo('2028-02-16 13:00:00');
        $this->announce();
        $this->announce();
        $this->travel(5)->days();
        $this->announce();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(ApiTokensEnding::class, fn (ApiTokensEnding $mail) => $mail->hasTo($this->user->email)
            && $mail->envelope()->subject === 'An AniTrack API token ends on March 1, 2028');
    }

    public function test_tokens_that_end_around_the_same_time_go_in_one_email(): void
    {
        Mail::fake();
        NewApiToken::make($this->user, 'First');
        $this->travel(5)->days();
        NewApiToken::make($this->user, 'Second');
        $this->travel(30)->days();
        NewApiToken::make($this->user, 'Much later');

        $this->travelTo('2028-02-17 09:00:00');
        $this->announce();
        $this->travel(6)->days();
        $this->announce();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(ApiTokensEnding::class, fn (ApiTokensEnding $mail) => array_column($mail->tokens, 'name') === ['First', 'Second']);

        $this->travelTo('2028-04-01 09:00:00');
        $this->announce();
        Mail::assertQueuedCount(2);
    }

    public function test_nobody_is_mailed_about_a_token_that_is_gone_or_has_no_end(): void
    {
        Mail::fake();
        $this->user->createToken('From before');
        NewApiToken::make($this->user, 'Revoked')->accessToken->delete();

        $closed = $this->person();
        NewApiToken::make($closed, 'Closed account');
        $closed->delete();

        $without = User::factory()->create();
        NewApiToken::make($without, 'No API for this account');

        $ended = $this->person();
        NewApiToken::make($ended, 'Ended already')->accessToken->forceFill(['expires_at' => '2028-02-19 00:00:00'])->save();

        $this->travelTo('2028-02-20 09:00:00');
        $this->announce();

        Mail::assertNothingQueued();
    }

    public function test_the_email_says_what_to_do_and_never_holds_the_token(): void
    {
        $token = NewApiToken::make($this->user, "My [site](https://example.com)\n\n# Big <b>name</b>");
        $extension = NewApiToken::make($this->user, 'Chrome Extension');

        $this->travelTo('2028-02-20 09:00:00');
        $this->announce();

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $html = $messages[0]->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Chrome Extension</strong> (the AniTrack Chrome extension) stops working on March 1, 2028', $html);
        $this->assertStringContainsString('sign out and sign in again', $html);
        $this->assertStringContainsString('make a new token in Settings', $html);
        $this->assertStringContainsString('/settings"', $html);
        // What people typed as a name is only text.
        $this->assertStringNotContainsString('href="https://example.com', $html);
        $this->assertStringNotContainsString('<b>name', $html);

        foreach ([$token, $extension] as $made) {
            $whole = $messages[0]->toString().$html;
            $this->assertStringNotContainsString(explode('|', $made->plainTextToken)[1], $whole);
            $this->assertStringNotContainsString($made->accessToken->token, $whole);
        }
    }

    public function test_an_email_that_couldnt_be_queued_is_tried_again_and_the_others_go_out(): void
    {
        NewApiToken::make($this->user, 'Mine');
        NewApiToken::make($this->person(), 'Theirs');
        $this->travelTo('2028-02-20 09:00:00');

        $sent = 0;
        Mail::shouldReceive('to')->times(3)->andReturnSelf();
        Mail::shouldReceive('send')->times(3)->andReturnUsing(function () use (&$sent) {
            if (++$sent === 1) {
                throw new RuntimeException('The queue is down');
            }
        });

        $this->artisan('api-tokens:announce-ending')->assertFailed();
        $this->artisan('api-tokens:announce-ending')->assertSuccessful();
        $this->artisan('api-tokens:announce-ending')->assertSuccessful();
        $this->assertSame(3, $sent);
    }

    /** The queue tries three times by itself; only then is the note taken back. */
    public function test_an_email_that_failed_for_good_is_due_again(): void
    {
        $token = NewApiToken::make($this->user, 'Mine')->accessToken;
        $token->forceFill(['ending_announced_at' => now()])->save();

        (new ApiTokensEnding([['id' => $token->id, 'name' => 'Mine', 'ends_on' => 'March 1, 2028', 'extension' => false]], 'https://example.com'))
            ->failed(new RuntimeException('Refused'));

        $this->assertNull($token->fresh()->ending_announced_at);
    }

    public function test_a_live_site_without_email_notes_nothing(): void
    {
        NewApiToken::make($this->user, 'Mine');
        $this->travelTo('2028-02-20 09:00:00');
        $this->app['env'] = 'production';

        $this->announce();

        $this->assertNull($this->user->tokens()->first()->ending_announced_at);
    }

    private function person(): User
    {
        $user = User::factory()->create(['timezone' => 'UTC']);
        Feature::for($user)->activate('public-api');

        return $user;
    }

    private function announce(): void
    {
        $this->artisan('api-tokens:announce-ending')->assertSuccessful();
    }
}
