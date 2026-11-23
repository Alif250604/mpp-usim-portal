<?php

namespace App\Mail;

use App\Models\Announcement;
use App\Models\EmailBroadcast;
use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * An announcement or volunteer program the MPP chose to e-mail to students (decision 30).
 * Unlike the status e-mails, it carries the item's public details (title, a short summary,
 * dates): these are the same for every student and already shown to every student in the
 * portal; nothing personal is included. Every e-mail has a one-click way to stop them.
 */
class BroadcastMail extends Mailable
{
    public function __construct(
        public readonly EmailBroadcast $broadcast,
        public readonly Announcement|VolunteerProgram $item,
        public readonly User $recipient,
    ) {
    }

    public function envelope(): Envelope
    {
        $prefix = $this->item instanceof Announcement ? 'MPP announcement' : 'MPP volunteer program';

        return new Envelope(subject: $prefix.': '.Str::limit($this->item->title, 120));
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>']);
    }

    public function content(): Content
    {
        $tz = config('app.display_timezone');

        if ($this->item instanceof Announcement) {
            $kind = 'Announcement';
            $summary = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $this->item->content))), 500);
            $facts = array_filter([
                'Event date' => $this->item->event_date?->format('l, j F Y'),
            ]);
            $url = route('announcements.show', $this->item);
            $button = 'Read the announcement';
        } else {
            $kind = 'Volunteer program';
            $summary = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $this->item->description))), 500);
            $facts = [
                'Date' => $this->item->event_date->format('l, j F Y'),
                'Venue' => $this->item->venue,
                'Register by' => $this->item->deadline->format('l, j F Y'),
            ];
            $url = route('volunteer.show', $this->item);
            $button = 'See the program and register';
        }

        return new Content(
            view: 'mail.broadcast',
            text: 'mail.broadcast-text',
            with: [
                'name' => $this->recipient->first_name,
                'kind' => $kind,
                'title' => $this->item->title,
                'summary' => $summary,
                'facts' => $facts,
                'url' => $url,
                'button' => $button,
                'unsubscribeUrl' => $this->unsubscribeUrl(),
                'settingsUrl' => route('account.settings'),
            ],
        );
    }

    private function unsubscribeUrl(): string
    {
        return URL::signedRoute('email.unsubscribe', ['user' => $this->recipient->getKey()]);
    }
}
