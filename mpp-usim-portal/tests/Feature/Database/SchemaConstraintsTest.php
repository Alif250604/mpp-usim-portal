<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Blueprint checks 1, 2, 5, 6 and 13 at DATABASE level: rows are inserted with
 * raw queries (bypassing models/services) to prove MariaDB itself refuses them.
 */
class SchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private function assertRejected(callable $insert, string $why): void
    {
        try {
            DB::transaction($insert);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail("Database accepted a row that must be rejected: {$why}");
    }

    private function user(array $attrs = []): int
    {
        return User::factory()->create($attrs)->user_id;
    }

    private function proposalRow(int $userId, array $overrides = []): array
    {
        return $overrides + [
            'user_id' => $userId, 'phase_id' => DB::table('proposal_phases')->min('phase_id'),
            'title' => 'T', 'description' => 'D', 'category' => 'C', 'budget' => '10.00',
            'event_date' => '2027-01-10', 'venue' => 'V', 'status' => 'pending', 'submission_version' => 1,
            'submitted_at' => '2026-11-01 00:00:00', 'last_submitted_at' => '2026-11-01 00:00:00',
        ];
    }

    /**
     * Engine-specific on purpose: MariaDB 10.4.32 is the only engine this project has been
     * tested on. MySQL 8.0.16+ passes the capability gate (CheckConstraints) but is untested;
     * running the suite on MySQL would need this assertion and the information_schema
     * queries below reviewed for MySQL first.
     */
    public function test_engine_is_mariadb_in_strict_mode_with_utc_session(): void
    {
        $this->assertSame('mariadb', DB::connection()->getDriverName());
        $this->assertStringContainsString('MariaDB', DB::scalar('SELECT VERSION()'));
        $this->assertStringContainsString('STRICT_TRANS_TABLES', DB::scalar('SELECT @@SESSION.sql_mode'));
        $this->assertSame('+00:00', DB::scalar('SELECT @@SESSION.time_zone'));
    }

    /**
     * The 14 blueprint constraints, plus 2 added for revision counters (review finding 3, a recorded deviation),
     * plus 2 for the template documents table (decision 29, 23 Nov 2026),
     * plus 2 for the e-mail broadcasts table (decision 30, 24 Nov 2026).
     */
    public function test_all_fourteen_blueprint_check_constraints_exist_plus_the_two_revision_checks(): void
    {
        $names = DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', 'like', 'ck\_%')
            ->pluck('CONSTRAINT_NAME')->sort()->values()->all();

        $this->assertSame([
            'ck_aduan_revision',
            'ck_announcements_expiry', 'ck_announcements_publication', 'ck_announcements_revision', 'ck_attachment_file_size', 'ck_attachment_version',
            'ck_broadcasts_cancel_pair', 'ck_broadcasts_counts',
            'ck_letterhead_issuance', 'ck_programs_deadline', 'ck_programs_slots',
            'ck_proposal_reports_outcomes', 'ck_proposal_reports_summary', // post-program report (decision 34)
            'ck_proposals_budget',
            'ck_proposals_submission_times', 'ck_proposals_version', 'ck_reviews_comment', 'ck_reviews_version',
            'ck_template_documents_size', 'ck_template_documents_title',
            'ck_users_student_matric', 'ck_users_verification_pair',
        ], $names);
    }

    public function test_revision_counters_below_one_are_rejected_by_the_engine(): void
    {
        $user = \App\Models\User::factory()->create();
        $reportId = DB::table('e_aduan')->insertGetId(['user_id' => $user->user_id, 'title' => 'T', 'description' => 'D', 'category' => 'Other']);
        $this->assertSame(1, (int) DB::table('e_aduan')->where('complaint_id', $reportId)->value('revision'), 'default revision is 1');

        $this->assertRejected(fn () => DB::table('e_aduan')->where('complaint_id', $reportId)->update(['revision' => 0]), 'e_aduan revision 0');
        $this->assertRejected(fn () => DB::table('announcements')->insert([
            'published_by' => $user->user_id, 'title' => 'T', 'content' => 'C', 'status' => 'draft', 'revision' => 0,
        ]), 'announcement revision 0');
    }

    /** Check 1 */
    public function test_duplicate_email_and_matric_fail_but_many_null_matrics_are_allowed(): void
    {
        $this->user(['email' => 'dup@usim.edu.my', 'matric_no' => '1234567']);

        $this->assertRejected(fn () => $this->user(['email' => 'dup@usim.edu.my']), 'duplicate email');
        $this->assertRejected(fn () => $this->user(['matric_no' => '1234567']), 'duplicate matric');

        User::factory()->admin()->count(3)->create(); // three admins with NULL matric_no
        $this->assertSame(3, User::whereNull('matric_no')->count());
    }

    public function test_student_without_matric_and_half_verification_pair_fail(): void
    {
        $this->assertRejected(fn () => $this->user(['role' => 'student', 'matric_no' => null]), 'student without matric');
        $owner = $this->user(['role' => 'owner', 'matric_no' => null]);
        $this->assertRejected(fn () => $this->user(['verified_by' => $owner, 'verified_at' => null]), 'verified_by without verified_at');
    }

    /** Check 2 */
    public function test_invalid_foreign_keys_fail_and_referenced_users_cannot_be_deleted(): void
    {
        $this->assertRejected(fn () => DB::table('proposals')->insert($this->proposalRow(999999)), 'proposal for missing user');

        $student = $this->user();
        DB::table('proposals')->insert($this->proposalRow($student));

        $this->assertRejected(fn () => DB::table('users')->where('user_id', $student)->delete(), 'deleting a referenced user');
        $this->assertDatabaseHas('users', ['user_id' => $student]);
    }

    /** Check 5 */
    public function test_negative_budget_zero_slots_and_deadline_after_event_fail(): void
    {
        $student = $this->user();
        $admin = $this->user(['role' => 'admin', 'matric_no' => null]);

        $this->assertRejected(fn () => DB::table('proposals')->insert($this->proposalRow($student, ['budget' => '-1.00'])), 'negative budget');
        $this->assertRejected(fn () => DB::table('proposals')->insert($this->proposalRow($student, ['last_submitted_at' => '2026-10-01 00:00:00'])), 'resubmitted before first submission');

        $program = ['created_by' => $admin, 'title' => 'P', 'description' => 'D', 'venue' => 'V', 'event_date' => '2027-01-10', 'deadline' => '2027-01-05', 'status' => 'open'];
        $this->assertRejected(fn () => DB::table('volunteer_programs')->insert($program + ['slots' => 0]), 'zero slots');
        $this->assertRejected(fn () => DB::table('volunteer_programs')->insert(['deadline' => '2027-01-11', 'slots' => 5] + $program), 'deadline after event');
    }

    /** Check 6 */
    public function test_revision_or_rejection_needs_a_comment_but_approval_may_have_none(): void
    {
        $student = $this->user();
        $admin = $this->user(['role' => 'admin', 'matric_no' => null]);
        $proposalId = DB::table('proposals')->insertGetId($this->proposalRow($student));

        $review = fn (array $o) => DB::table('proposal_reviews')->insert($o + [
            'proposal_id' => $proposalId, 'reviewer_id' => $admin, 'submission_snapshot' => '{}', 'reviewed_at' => '2026-11-02 00:00:00',
        ]);

        $this->assertRejected(fn () => $review(['submission_version' => 1, 'decision' => 'revision_requested', 'comments' => null]), 'revision without comment');
        $this->assertRejected(fn () => $review(['submission_version' => 1, 'decision' => 'rejected', 'comments' => '   ']), 'rejection with blank comment');

        $review(['submission_version' => 1, 'decision' => 'approved', 'comments' => null]);
        $this->assertDatabaseCount('proposal_reviews', 1);

        // Check 7 (database safeguard): one decision per proposal version.
        $this->assertRejected(fn () => $review(['submission_version' => 1, 'decision' => 'approved', 'comments' => null]), 'second decision for same version');
    }

    /** Check 13 */
    public function test_letterhead_issuance_fields_must_be_complete_together(): void
    {
        $student = $this->user();
        $admin = $this->user(['role' => 'admin', 'matric_no' => null]);
        $base = ['user_id' => $student, 'purpose' => 'P', 'template_type' => 'general'];

        $this->assertRejected(fn () => DB::table('letterhead_requests')->insert($base + ['status' => 'pending', 'file_path' => 'letterhead_issued/x.pdf']), 'pending with a PDF');
        $this->assertRejected(fn () => DB::table('letterhead_requests')->insert($base + ['status' => 'issued', 'issued_by' => $admin, 'issued_at' => now()]), 'issued without PDF');
        $this->assertRejected(fn () => DB::table('letterhead_requests')->insert($base + ['status' => 'issued', 'issued_by' => $admin, 'issued_at' => now(), 'file_path' => '  ']), 'issued with blank PDF path');

        DB::table('letterhead_requests')->insert($base + ['status' => 'issued', 'issued_by' => $admin, 'issued_at' => now(), 'file_path' => 'letterhead_issued/ok.pdf']);
        $this->assertDatabaseCount('letterhead_requests', 1);
    }

    public function test_attachment_version_rule_and_positive_size(): void
    {
        $student = $this->user();
        $row = ['uploaded_by' => $student, 'entity_id' => 1, 'file_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'uploaded_at' => now()];

        $this->assertRejected(fn () => DB::table('attachments')->insert($row + ['entity_type' => 'proposal', 'storage_path' => 'a', 'submission_version' => null]), 'proposal file without version');
        $this->assertRejected(fn () => DB::table('attachments')->insert($row + ['entity_type' => 'e_aduan', 'storage_path' => 'b', 'submission_version' => 1]), 'e_aduan file with version');
        $this->assertRejected(fn () => DB::table('attachments')->insert(['file_size' => 0, 'entity_type' => 'e_aduan', 'storage_path' => 'c'] + $row), 'empty file');
        $this->assertRejected(fn () => DB::table('attachments')->insert($row + ['entity_type' => 'invoice', 'storage_path' => 'd']), 'unknown parent type');
    }

    public function test_published_announcement_needs_publication_time_and_expiry_after_it(): void
    {
        $admin = $this->user(['role' => 'admin', 'matric_no' => null]);
        $row = ['published_by' => $admin, 'title' => 'T', 'content' => 'C'];

        $this->assertRejected(fn () => DB::table('announcements')->insert($row + ['status' => 'published']), 'published without published_at');
        $this->assertRejected(fn () => DB::table('announcements')->insert($row + ['status' => 'published', 'published_at' => '2026-11-10 00:00:00', 'expires_at' => '2026-11-09 00:00:00']), 'expires before publication');
    }

    public function test_enum_columns_reject_arbitrary_strings(): void
    {
        $student = $this->user();
        $this->assertRejected(fn () => DB::table('proposals')->insert($this->proposalRow($student, ['status' => 'withdrawn'])), 'unknown proposal status');
    }
}
