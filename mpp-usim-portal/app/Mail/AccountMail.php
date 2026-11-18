<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One account e-mail (verification, password reset, password changed): heading, text, one button. */
class AccountMail extends Mailable
{
    /** @param list<string> $lines */
    public function __construct(
        public readonly User $recipient,
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly array $lines,
        public readonly string $buttonLabel,
        public readonly string $url,
        public readonly string $note,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.account',
            text: 'mail.account-text',
            with: [
                'name' => $this->recipient->first_name,
                'heading' => $this->heading,
                'lines' => $this->lines,
                'buttonLabel' => $this->buttonLabel,
                'url' => $this->url,
                'note' => $this->note,
            ],
        );
    }
}
