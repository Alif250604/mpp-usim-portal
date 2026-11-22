<?php

namespace App\Support;

use BackedEnum;

/**
 * The one place that decides a status label's colour (22 Nov 2026, audit finding 3).
 * Tones: waiting, action (the person must act), progress, done, refused, closed. The word always names the status;
 * the tone only groups it. Styles: .status-* in public/css/app.css.
 */
final class StatusTone
{
    public const TONES = [
        'account' => ['active' => 'done', 'pending' => 'waiting', 'rejected' => 'refused', 'suspended' => 'closed'],
        'proposal' => ['pending' => 'waiting', 'under_review' => 'progress', 'revision_requested' => 'action', 'approved' => 'done', 'rejected' => 'refused'],
        'aduan' => ['open' => 'waiting', 'in_progress' => 'progress', 'resolved' => 'done', 'closed' => 'closed'],
        'letterhead' => ['pending' => 'waiting', 'issued' => 'done', 'rejected' => 'refused'],
        'announcement' => ['draft' => 'waiting', 'published' => 'done', 'archived' => 'closed'],
        // Volunteer availability: only "open" is good news; full, registration closed, closed and completed are all closed.
        'program' => ['open' => 'done'],
        'phase' => ['open' => 'done', 'upcoming' => 'waiting', 'closed' => 'closed'],
    ];

    /** CSS class for a status, e.g. css('proposal', ProposalStatus::Approved) is "status-done". Unknown values are "closed". */
    public static function css(string $kind, BackedEnum|string|null $value): string
    {
        $value = $value instanceof BackedEnum ? $value->value : (string) $value;

        return 'status-'.(self::TONES[$kind][$value] ?? 'closed');
    }
}
