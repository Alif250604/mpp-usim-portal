<?php

namespace App\Support;

use App\Enums\AduanStatus;
use App\Enums\ProposalStatus;
use App\Models\User;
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
            'proposal_review_started' => 'The MPP started reviewing your event proposal.',
            'proposal_decided' => 'A decision was recorded on your event proposal: '.ProposalStatus::labelFor($status).'.',
            'proposal_document_added' => 'The MPP attached the approval document to your event proposal.',
            'letterhead_requested' => 'A new letterhead request is waiting to be processed.',
            'letterhead_processed' => $status === 'issued'
                ? 'Your letterhead was issued and is ready to download.'
                : 'Your letterhead request was not issued.',
            'e_aduan_submitted' => 'A new E-Aduan report was submitted.',
            'e_aduan_status_changed' => 'Your E-Aduan report was updated to '.AduanStatus::labelFor($status).'.',
            'volunteer_registered' => 'Your volunteer registration was recorded.',
            'volunteer_cancelled' => 'Your volunteer registration was cancelled and your place was released.',
            'volunteer_program_updated' => 'The MPP updated the details of a volunteer program you registered for.',
            'account_reactivated' => 'Your account is active again. You can sign in to the MPP USIM Portal.',
            'account_role_changed' => 'Your account type was changed to '.(in_array($status, User::ROLES, true) ? User::roleLabel($status) : 'a new role').'. Please sign in again.',
            'account_verified' => 'Your account was verified. Welcome to the MPP USIM Portal.',
            'proposal_received' => ($data['submission_version'] ?? 1) > 1
                ? 'Your revised event proposal (version '.$data['submission_version'].') was received and is waiting for review.'
                : 'Your event proposal was received and is waiting for review.',
            'letterhead_received' => 'Your letterhead request was received and is waiting to be processed.',
            'e_aduan_received' => 'Your E-Aduan report was received. The MPP will review it.',
            default => 'You have a new update.',
        };
    }

    /**
     * Searchable wording per notification type (decision 34): the module name and the message as the
     * list shows it, for every status the message can mention.
     *
     * @return array<string, string> type => text
     */
    public static function searchLabels(): array
    {
        $labels = [];
        foreach (\App\Services\NotificationService::TYPES as $type) {
            $texts = [];
            foreach ([null, ...ProposalStatus::values(), ...AduanStatus::values(), 'issued', 'rejected', ...User::ROLES] as $status) {
                foreach ([1, 2] as $version) {
                    $n = new UserNotification;
                    $n->forceFill(['type' => $type, 'data' => array_filter(['status' => $status, 'submission_version' => $version, 'entity_type' => self::entityFor($type)])]);
                    $texts[self::message($n)] = true;
                    $texts[self::module($n)] = true;
                }
            }
            $labels[$type] = implode(' | ', array_keys($texts));
        }

        return $labels;
    }

    private static function entityFor(string $type): ?string
    {
        return match (true) {
            str_starts_with($type, 'proposal_') => 'proposal',
            str_starts_with($type, 'letterhead_') => 'letterhead_request',
            str_starts_with($type, 'e_aduan_') => 'e_aduan',
            str_starts_with($type, 'volunteer_') => 'volunteer_program',
            str_starts_with($type, 'account_') => 'user',
            default => null,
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
