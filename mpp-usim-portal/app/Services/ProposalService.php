<?php

namespace App\Services;

use App\Enums\ProposalStatus;
use App\Enums\ReviewDecision;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\NotPermittedException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\Proposal;
use App\Models\ProposalPhase;
use App\Models\ProposalReport;
use App\Models\ProposalReview;
use App\Models\User;
use App\Services\Concerns\ChecksActor;
use App\Services\Files\AttachmentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Event proposal workflow (blueprint "State rules" and "Atomic operations").
 *
 *   (none) --submit--> pending v1
 *   pending --startReview--> under_review
 *   pending|under_review --decide--> approved | revision_requested | rejected  (+ review row)
 *   revision_requested --resubmit--> pending, version + 1
 *
 * Every write (business row, review, attachment metadata, notification, audit)
 * happens in one transaction; the proposal row is locked FOR UPDATE first.
 */
class ProposalService
{
    use ChecksActor;

    public function __construct(
        private readonly AttachmentService $files,
        private readonly NotificationService $notifications,
    ) {
    }

    /** @param array{title:string,description:string,category:string,budget:string|float,event_date:string,venue:string} $data */
    /**
     * A new proposal goes into the phase that is open now (20 Nov 2026) and is refused when none is open.
     * $phase is passed only by seeders and tests; the web form never sets it.
     */
    public function submit(User $student, array $data, UploadedFile $document, ?ProposalPhase $phase = null): Proposal
    {
        $staged = [$this->files->stage($document, 'proposal')];

        return $this->files->withStaged($staged, function () use ($student, $data, $staged, $phase) {
            $student = $this->requireActive($student, User::ROLE_STUDENT);
            $phase ??= ProposalPhase::current();
            if ($phase === null) {
                throw new InvalidTransitionException(ProposalPhase::closedMessage());
            }
            $now = now();

            $proposal = new Proposal($data);
            $proposal->forceFill([
                'user_id' => $student->getKey(),
                'phase_id' => $phase->getKey(),
                'status' => ProposalStatus::Pending,
                'submission_version' => 1,
                'submitted_at' => $now,
                'last_submitted_at' => $now,
            ])->save();

            $this->files->record($student, $proposal, $staged[0], 1);

            AuditLogger::log($student, 'proposal_submitted', $proposal, [
                'to_status' => ProposalStatus::Pending->value,
                'submission_version' => 1,
                'phase' => $phase->name,
            ]);
            $this->notifications->notifyActiveAdmins('proposal_submitted', $this->ref($proposal));
            // Receipt to the student (decision 30, 24 Nov 2026).
            $this->notifications->notify($student, 'proposal_received', $this->ref($proposal) + ['submission_version' => 1]);

            return $proposal;
        }, $student);
    }

    /** Explicit "Start review" — the only way into under_review. Opening a page never changes status. */
    public function startReview(User $admin, int $proposalId, int $expectedVersion): Proposal
    {
        return DB::transaction(function () use ($admin, $proposalId, $expectedVersion) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $proposal = $this->lock($proposalId);

            if ($proposal->submission_version !== $expectedVersion) {
                throw new StaleRecordException;
            }
            if ($proposal->status !== ProposalStatus::Pending) {
                throw new StaleRecordException;
            }

            $proposal->status = ProposalStatus::UnderReview;
            $proposal->save();

            AuditLogger::log($admin, 'proposal_review_started', $proposal, [
                'from_status' => ProposalStatus::Pending->value,
                'to_status' => ProposalStatus::UnderReview->value,
                'submission_version' => $proposal->submission_version,
            ]);
            $this->notifications->notify($proposal->user_id, 'proposal_review_started', $this->ref($proposal));

            return $proposal;
        });
    }

    /**
     * Record one decision for the version the administrator was reviewing.
     * Returns a conflict (StaleRecordException) if status or version moved on.
     */
    public function decide(
        User $admin,
        int $proposalId,
        ProposalStatus $expectedStatus,
        int $expectedVersion,
        ReviewDecision $decision,
        ?string $comments,
        ?UploadedFile $approvalDocument = null,
    ): ProposalReview {
        $comments = $comments === null ? null : trim($comments);

        if ($decision !== ReviewDecision::Approved && ($comments === null || $comments === '')) {
            throw new InvalidArgumentException('A comment is required to request a revision or reject a proposal.');
        }
        if ($approvalDocument && $decision !== ReviewDecision::Approved) {
            throw new InvalidArgumentException('An approval document can only be attached when you approve the proposal.');
        }

        // Validate and store the file BEFORE any row lock (blueprint file handling).
        $staged = $approvalDocument ? [$this->files->stage($approvalDocument, 'proposal_decision')] : [];

        return $this->files->withStaged($staged, function () use ($admin, $proposalId, $expectedStatus, $expectedVersion, $decision, $comments, $staged) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $proposal = $this->lock($proposalId);

            if ($proposal->status !== $expectedStatus
                || $proposal->submission_version !== $expectedVersion
                || ! $proposal->isReviewable()) {
                throw new StaleRecordException;
            }

            // Snapshot from the locked database row, never from browser input.
            $attachmentIds = $proposal->currentAttachments()->pluck('attachment_id')->all();
            $snapshot = [
                'schema_version' => 1,
                'title' => $proposal->title,
                'description' => $proposal->description,
                'category' => $proposal->category,
                'budget' => (string) $proposal->budget,
                'event_date' => $proposal->event_date->toDateString(),
                'venue' => $proposal->venue,
                'submitted_at' => $proposal->submitted_at->utc()->toIso8601String(),
                'last_submitted_at' => $proposal->last_submitted_at->utc()->toIso8601String(),
                'attachment_ids' => $attachmentIds,
            ];

            $from = $proposal->status;

            $review = new ProposalReview;
            $review->forceFill([
                'proposal_id' => $proposal->getKey(),
                'reviewer_id' => $admin->getKey(),
                'submission_version' => $proposal->submission_version,
                'decision' => $decision,
                'comments' => $comments === '' ? null : $comments,
                'submission_snapshot' => $snapshot,
                'reviewed_at' => now(),
            ]);

            try {
                $review->save();
            } catch (UniqueConstraintViolationException) {
                // uq_review_per_version: a second decision for the same version.
                throw new StaleRecordException;
            }

            $proposal->status = ProposalStatus::from($decision->value);
            $proposal->save();

            $document = $staged ? $this->files->record($admin, $review, $staged[0]) : null;

            $this->notifications->notify($proposal->user_id, 'proposal_decided', $this->ref($proposal) + [
                'status' => $proposal->status->value,
            ]);
            AuditLogger::log($admin, 'proposal_'.$decision->value, $proposal, array_filter([
                'from_status' => $from->value,
                'to_status' => $proposal->status->value,
                'submission_version' => $proposal->submission_version,
                'decision' => $decision->value,
                'attachment_id' => $document?->getKey(),
            ]));

            return $review;
        }, $admin);
    }

    /**
     * Attach the signed approval document to an already approved proposal (decided by the
     * researcher, 17 Nov 2026), for when the letter is signed after the decision. The file is
     * linked to the approving review; the review row itself is never changed. A later upload
     * adds a newer document; earlier ones are kept.
     */
    public function attachApprovalDocument(User $admin, int $proposalId, UploadedFile $document): \App\Models\Attachment
    {
        $staged = [$this->files->stage($document, 'proposal_decision')];

        return $this->files->withStaged($staged, function () use ($admin, $proposalId, $staged) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $proposal = $this->lock($proposalId);

            $review = $proposal->status === ProposalStatus::Approved
                ? $proposal->reviews()->where('decision', ReviewDecision::Approved->value)
                    ->where('submission_version', $proposal->submission_version)->first()
                : null;

            if ($review === null) {
                throw new InvalidTransitionException('An approval document can only be attached to an approved proposal.');
            }

            $attachment = $this->files->record($admin, $review, $staged[0]);

            $this->notifications->notify($proposal->user_id, 'proposal_document_added', $this->ref($proposal));
            AuditLogger::log($admin, 'proposal_approval_document_added', $proposal, [
                'submission_version' => $proposal->submission_version,
                'attachment_id' => $attachment->getKey(),
            ]);

            return $attachment;
        }, $admin);
    }

    /**
     * Owning student resubmits after a revision request: version + 1, back to pending.
     *
     * With a new $document, that file becomes the new version's Kertas Kerja.
     * Without one, the previous version's file(s) are reused as IMMUTABLE COPIES
     * under new private paths (blueprint): old rows/files are never moved.
     */
    public function resubmit(User $student, int $proposalId, int $expectedVersion, array $data, ?UploadedFile $document = null): Proposal
    {
        if ($document) {
            $staged = [$this->files->stage($document, 'proposal')];
        } else {
            $previous = Proposal::query()->whereKey($proposalId)->firstOrFail()->attachments()
                ->where('submission_version', $expectedVersion)->orderBy('attachment_id')->get();

            if ($previous->isEmpty()) {
                throw new InvalidTransitionException('Please attach the Kertas Kerja document.');
            }

            $staged = $this->files->stageCopies($previous->all(), 'proposal');
        }

        return $this->files->withStaged($staged, function () use ($student, $proposalId, $expectedVersion, $data, $staged) {
            $student = $this->requireActive($student, User::ROLE_STUDENT);
            $proposal = $this->lock($proposalId);

            if ($proposal->user_id !== $student->getKey()) {
                throw new NotPermittedException;
            }
            if ($proposal->submission_version !== $expectedVersion) {
                throw new StaleRecordException;
            }
            if ($proposal->status !== ProposalStatus::RevisionRequested) {
                throw new InvalidTransitionException('Only a proposal with a requested revision can be resubmitted.');
            }

            $proposal->fill($data);
            $proposal->forceFill([
                'status' => ProposalStatus::Pending,
                'submission_version' => $proposal->submission_version + 1,
                'last_submitted_at' => now(),
            ])->save();

            // New immutable file(s) for the new version; earlier files stay untouched.
            foreach ($staged as $file) {
                $this->files->record($student, $proposal, $file, $proposal->submission_version);
            }

            AuditLogger::log($student, 'proposal_resubmitted', $proposal, [
                'from_status' => ProposalStatus::RevisionRequested->value,
                'to_status' => ProposalStatus::Pending->value,
                'submission_version' => $proposal->submission_version,
            ]);
            $this->notifications->notifyActiveAdmins('proposal_resubmitted', $this->ref($proposal));
            // Receipt to the student (decision 30, 24 Nov 2026).
            $this->notifications->notify($student, 'proposal_received', $this->ref($proposal) + ['submission_version' => $proposal->submission_version]);

            return $proposal;
        }, $student);
    }

    /**
     * Post-program report by the organising student (decision 34, 26 Nov 2026). Checked again here
     * with the proposal row locked: owner, approved, event date passed, no report yet. A second
     * request (double click, retry, second tab) waits for the lock and is then refused; the unique
     * key on proposal_reports.proposal_id refuses it even if this check were bypassed.
     *
     * @param array{summary:string,outcomes:string,participants:int|null} $data
     */
    public function submitReport(User $student, int $proposalId, array $data): ProposalReport
    {
        return DB::transaction(function () use ($student, $proposalId, $data) {
            $student = $this->requireActive($student, User::ROLE_STUDENT);
            $proposal = $this->lock($proposalId);

            if ($proposal->user_id !== $student->getKey()) {
                throw new NotPermittedException;
            }
            if ($proposal->status !== ProposalStatus::Approved) {
                throw new InvalidTransitionException('A post-program report can only be sent for an approved proposal.');
            }
            if (! $proposal->eventHasEnded()) {
                throw new InvalidTransitionException('The post-program report opens the day after the event date ('.$proposal->event_date->format('j M Y').').');
            }
            if ($proposal->report()->exists()) {
                throw new InvalidTransitionException('The post-program report for this proposal has already been submitted.');
            }

            $report = new ProposalReport;
            $report->forceFill([
                'proposal_id' => $proposal->getKey(),
                'submitted_by' => $student->getKey(),
                'summary' => trim($data['summary']),
                'outcomes' => trim($data['outcomes']),
                'participants' => $data['participants'] ?? null,
                'submitted_at' => now(),
            ]);

            try {
                $report->save();
            } catch (UniqueConstraintViolationException) {
                // uq_proposal_reports_proposal: a report already exists for this proposal.
                throw new InvalidTransitionException('The post-program report for this proposal has already been submitted.');
            }

            AuditLogger::log($student, 'proposal_report_submitted', $proposal, [
                'report_id' => $report->getKey(),
                'submission_version' => $proposal->submission_version,
            ]);

            return $report;
        });
    }

    private function lock(int $proposalId): Proposal
    {
        return Proposal::query()->whereKey($proposalId)->lockForUpdate()->firstOrFail();
    }

    private function ref(Proposal $proposal): array
    {
        return [
            'entity_type' => 'proposal',
            'entity_id' => $proposal->getKey(),
            'submission_version' => $proposal->submission_version,
        ];
    }
}
