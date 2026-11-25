<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded action. Append-only; written only through App\Services\AuditLogger,
 * whose details allowlist keeps secrets and complaint content out.
 */
class AuditLog extends Model
{
    use AppendOnly;

    protected $table = 'audit_logs';

    protected $primaryKey = 'log_id';

    /** Uses the `timestamp` column instead of created_at/updated_at. */
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'timestamp' => 'datetime',
            'details' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** Human-readable label for an action name. */
    public static function actionLabel(string $action): string
    {
        return match ($action) {
            'account_registered' => 'Account registered',
            'account_approved' => 'Account approved',
            'account_rejected' => 'Account rejected',
            'account_identifiers_released' => 'Matric number and email released',
            'account_status_changed' => 'Account status changed',
            'account_deleted_by_student' => 'Account deleted by the student',
            'profile_updated' => 'Profile updated',
            'password_changed' => 'Password changed in Settings',
            'account_locked' => 'Account locked after 3 wrong passwords',
            'account_unlocked' => 'Account unlocked by the System Owner',
            'volunteer_list_downloaded' => 'Volunteer list downloaded',
            'proposal_phase_created' => 'Proposal phase added',
            'proposal_phase_updated' => 'Proposal phase edited',
            'proposal_phase_mode_changed' => 'Proposal phase opened or closed by hand',
            'proposal_phase_changed' => 'Proposal moved to another phase',
            'proposal_phase_report_downloaded' => 'Phase report downloaded',
            'letterhead_report_downloaded' => 'Letterhead report downloaded',
            'account_role_changed' => 'Account role changed',
            'owner_created' => 'Owner account created (setup)',
            'email_verification_sent' => 'E-mail confirmation link sent',
            'email_verified' => 'E-mail address confirmed',
            'password_reset_requested' => 'Password reset link sent',
            'password_reset' => 'Password reset',
            'login' => 'Signed in',
            'logout' => 'Signed out',
            'proposal_submitted' => 'Event proposal submitted',
            'proposal_resubmitted' => 'Event proposal resubmitted',
            'proposal_report_submitted' => 'Post-program report submitted',
            'proposal_review_started' => 'Proposal review started',
            'proposal_approved' => 'Proposal approved',
            'proposal_revision_requested' => 'Proposal revision requested',
            'proposal_rejected' => 'Proposal rejected',
            'letterhead_requested' => 'Letterhead requested',
            'letterhead_issued' => 'Letterhead issued',
            'letterhead_rejected' => 'Letterhead request rejected',
            'letterhead_downloaded' => 'Issued letterhead downloaded',
            'announcement_created' => 'Announcement draft created',
            'announcement_published' => 'Announcement published',
            'announcement_updated' => 'Announcement edited',
            'announcement_archived' => 'Announcement archived',
            'volunteer_program_created' => 'Volunteer program created',
            'volunteer_program_slots_changed' => 'Volunteer slots changed',
            'volunteer_program_closed' => 'Volunteer registration closed',
            'volunteer_program_completed' => 'Volunteer program completed',
            'volunteer_registered' => 'Volunteer registered',
            'volunteer_cancelled' => 'Volunteer registration cancelled',
            'volunteer_program_details_changed' => 'Volunteer poster or group details changed',
            'proposal_approval_document_added' => 'Proposal approval document attached',
            'e_aduan_submitted' => 'E-Aduan report submitted',
            'e_aduan_updated' => 'E-Aduan report updated',
            'file_downloaded' => 'File downloaded',
            'template_document_uploaded' => 'Form or template uploaded',
            'template_document_replaced' => 'Form or template replaced with a new version',
            'template_document_hidden' => 'Form or template hidden from students',
            'template_document_shown' => 'Form or template offered to students again',
            'email_broadcast_scheduled' => 'E-mail to students scheduled',
            'email_broadcast_rescheduled' => 'E-mail to students rescheduled',
            'email_broadcast_cancelled' => 'E-mail to students cancelled',
            'email_broadcast_started' => 'E-mail to students started sending',
            'email_broadcast_finished' => 'E-mail to students finished sending',
            'broadcast_emails_changed' => 'MPP e-mails turned on or off',
            default => ucfirst(str_replace('_', ' ', $action)),
        };
    }
}
