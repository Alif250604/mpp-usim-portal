<?php

namespace App\Support;

use App\Enums\AduanStatus;
use App\Enums\ProposalStatus;
use App\Models\UserNotification;

/**
 * Human-readable wording for the allowlisted notification types. The status in
 * the notification is what happened at that moment; the related record page
 * always shows the current state.
 */
final class NotificationText
{
    public static function message(UserNotification $n): string
    {
        $data = $n->data ?? [];
        $status = $data['status'] ?? null;

        return match ($n->type) {
            'proposal_submitted' => 'A new event proposal was submitted for review.',
            'proposal_resubmitted' => 'A revised event proposal was resubmitted (version '.($data['submission_version'] ?? '?').').',
            'proposal_decided' => 'A decision was recorded on your event proposal: '.ProposalStatus::labelFor($status).'.',
            'proposal_document_added' => 'The MPP attached the approval document to your event proposal.',
            'letterhead_requested' => 'A new letterhead request is waiting to be processed.',
            'letterhead_processed' => $status === 'issued'
                ? 'Your letterhead was issued and is ready to download.'
                : 'Your letterhead request was not issued.',
            'e_aduan_submitted' => 'A new E-Aduan report was submitted.',
            'e_aduan_status_changed' => 'Your E-Aduan report was updated to '.AduanStatus::labelFor($status).'.',
            'volunteer_registered' => 'Your volunteer registration was recorded.',
            'account_verified' => 'Your account was verified. Welcome to the MPP USIM Portal.',
            default => 'You have a new update.',
        };
    }

    public static function module(UserNotification $n): string
    {
        return match ($n->data['entity_type'] ?? null) {
            'proposal' => 'Event proposals',
            'letterhead_request' => 'Letterhead',
            'e_aduan' => 'E-Aduan',
            'volunteer_program' => 'Volunteer',
            'user' => 'Account',
            default => 'Portal',
        };
    }
}
