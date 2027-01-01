<?php

namespace App\Mail;

use App\Support\ApiTokenEnding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/** To someone whose API tokens end soon (card 9041). Names and dates only: a token itself is never known here. */
class ApiTokensEnding extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** @param  list<array{id: int, name: string, ends_on: string, extension: bool}>  $tokens */
    public function __construct(
        public readonly array $tokens,
        public readonly string $settingsUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: count($this->tokens) === 1
            ? "An AniTrack API token ends on {$this->tokens[0]['ends_on']}"
            : 'Some of your AniTrack API tokens end soon');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.api-tokens-ending', with: [
            'forExtension' => in_array(true, array_column($this->tokens, 'extension'), true),
            'forOthers' => in_array(false, array_column($this->tokens, 'extension'), true),
        ]);
    }

    /** After the last try nobody was told, so tomorrow's run may try again. */
    public function failed(Throwable $e): void
    {
        ApiTokenEnding::forget(array_column($this->tokens, 'id'));
    }
}
