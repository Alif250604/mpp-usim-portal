<?php

namespace App\Mail;

use App\Models\User;
use App\Models\UserNotification;
use App\Support\NotificationText;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The e-mail copy of an in-app notification.
 *
 * Privacy (PDPA 2010): it holds the same short wording as the in-app message and a link to
 * the portal, never record titles, comments, complaint text or files. The details are seen
 * only after signing in, through the record's normal access checks.
 */
class NotificationMail extends Mailable
{
    public function __construct(public readonly UserNotification $notification, public readonly User $recipient)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'MPP USIM Portal: '.NotificationText::module($this->notification).' update');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.notification',
            text: 'mail.notification-text',
            with: [
                'name' => $this->recipient->first_name,
                'module' => NotificationText::module($this->notification),
                'messageText' => NotificationText::message($this->notification),
                'url' => route('notifications.index'),
            ],
        );
    }
}
