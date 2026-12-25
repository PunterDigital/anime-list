<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To someone whose account an admin deleted (card 6933). Plain values: the account may be gone by the time it is sent. */
class AccountDeletionScheduled extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly string $username,
        public readonly string $erasedOn,
        public readonly string $loginUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your AniTrack account will be deleted on {$this->erasedOn}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.account-deletion-scheduled');
    }
}
