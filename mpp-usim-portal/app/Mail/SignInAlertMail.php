<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/** "New sign-in" e-mail: the time, IP address and device of one successful sign-in. */
class SignInAlertMail extends Mailable
{
    public function __construct(
        public readonly User $recipient,
        public readonly Carbon $signedInAt,
        public readonly string $ipAddress,
        public readonly string $device,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'MPP USIM Portal: new sign-in to your account');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.sign-in-alert',
            text: 'mail.sign-in-alert-text',
            with: [
                'name' => $this->recipient->first_name,
                'when' => $this->signedInAt->format('j M Y, g:i A').' (Malaysia time)',
                'ip' => $this->ipAddress,
                'device' => $this->device,
                'url' => route('login'),
            ],
        );
    }
}
