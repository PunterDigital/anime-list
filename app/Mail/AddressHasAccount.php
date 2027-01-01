<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To an address that has an account already, when someone signs up or changes to it (card 7150). */
class AddressHasAccount extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly string $loginUrl,
        public readonly string $contactUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You already have an AniTrack account');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.address-has-account');
    }
}
