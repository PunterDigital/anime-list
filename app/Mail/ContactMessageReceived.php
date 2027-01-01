<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class ContactMessageReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly ContactMessage $contactMessage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[AniTrack contact] '.$this->contactMessage->subject,
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.contact-message-received',
            with: [
                'contactMessage' => $this->contactMessage,
                'asTyped' => self::asTyped(...),
            ],
        );
    }

    /**
     * What someone typed, line for line, for inside an HTML block of the template. Markdown
     * isn't read there, as long as no line is empty: the line breaks see to that (card 7171).
     */
    private static function asTyped(?string $text): HtmlString
    {
        return new HtmlString(nl2br(e(str_replace(["\r\n", "\r"], "\n", (string) $text))));
    }
}
