<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Writes audit_logs rows. Call inside the same DB transaction as the business
 * change so a rolled-back action leaves no audit record.
 *
 * Payload contract (blueprint): only allowlisted status/version metadata is
 * kept — never passwords, tokens, complaint text, file paths or file bytes.
 */
class AuditLogger
{
    /** target_entity aliases (blueprint uses e.g. 'proposal', not table names). */
    private const TARGETS = [
        User::class => 'user',
        Proposal::class => 'proposal',
        Announcement::class => 'announcement',
        EAduan::class => 'e_aduan',
        LetterheadRequest::class => 'letterhead_request',
        VolunteerProgram::class => 'volunteer_program',
        VolunteerRegistration::class => 'volunteer_registration',
        Attachment::class => 'attachment',
        \App\Models\ProposalPhase::class => 'proposal_phase',
        \App\Models\TemplateDocument::class => 'template_document',
        \App\Models\EmailBroadcast::class => 'email_broadcast',
    ];

    /** Keys permitted in `details`; anything else is dropped. */
    private const ALLOWED_DETAIL_KEYS = [
        'from_status', 'to_status', 'submission_version', 'decision',
        'role', 'requested_role', 'from_role', 'to_role',
        'priority', 'from_priority', 'to_priority', 'reason_code',
        'program_id', 'entity_type', 'entity_id', 'attachment_id', 'poster',
        'via', 'ip',
        // Names of the profile fields a student changed (never their values), 19 Nov 2026.
        'fields',
        // Proposal phases (20 Nov 2026): phase names only.
        'phase', 'from_phase', 'to_phase',
        // Template documents (decision 29, 23 Nov 2026): document group and the replaced version's id.
        'category', 'previous_id',
        // MPP e-mails to students (decision 30, 24 Nov 2026): when, and how many (never addresses).
        'scheduled_at', 'recipients', 'sent', 'failed',
    ];

    /**
     * Reason codes per module (decided 16 Nov 2026). Stored only in audit
     * metadata; never free text, never shown to students in this version.
     */
    public const E_ADUAN_CLOSE_REASONS = ['duplicate', 'invalid', 'out_of_scope', 'other'];

    public const LETTERHEAD_REJECT_REASONS = ['incomplete', 'not_eligible', 'insufficient_time', 'duplicate', 'other'];

    /** Union of all module lists (final safety check in log()). */
    public const REASON_CODES = ['duplicate', 'invalid', 'out_of_scope', 'incomplete', 'not_eligible', 'insufficient_time', 'other'];

    public static function log(?User $actor, string $action, Model $target, array $details = []): AuditLog
    {
        $alias = self::TARGETS[$target::class] ?? null;

        if ($alias === null) {
            throw new InvalidArgumentException('No audit target alias for '.$target::class);
        }

        if (isset($details['reason_code']) && ! in_array($details['reason_code'], self::REASON_CODES, true)) {
            throw new InvalidArgumentException('Unknown audit reason code.');
        }

        $request = request();
        if ($request && ! app()->runningInConsole()) {
            $details['ip'] = $request->ip();
        }

        $details = array_intersect_key($details, array_flip(self::ALLOWED_DETAIL_KEYS));

        $log = new AuditLog;
        $log->forceFill([
            'user_id' => $actor?->getKey(),
            'action_performed' => $action,
            'target_entity' => $alias,
            'target_id' => $target->getKey(),
            'timestamp' => now(),
            'details' => $details ?: null,
        ])->save();

        return $log;
    }
}
