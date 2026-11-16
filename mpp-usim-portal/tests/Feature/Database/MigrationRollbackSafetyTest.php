<?php

namespace Tests\Feature\Database;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Review finding 2: a rollback must never lose data silently. Each lossy down() refuses
 * BEFORE any DDL runs, so the schema is unchanged after a refusal. (The refusal happens
 * before the first ALTER, so the test's wrapping transaction is never implicitly committed.)
 */
class MigrationRollbackSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function migration(string $name): object
    {
        return require database_path("migrations/{$name}.php");
    }

    private function columnLength(string $table, string $column): int
    {
        return (int) DB::scalar('SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
    }

    private function assertUsersSchemaUnchanged(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['verified_by', 'verified_at', 'remember_token']));
        $this->assertFalse(Schema::hasColumn('users', 'portal_id'));
        $this->assertSame(150, $this->columnLength('users', 'first_name'));
        $this->assertSame(150, $this->columnLength('users', 'last_name'));
        $this->assertSame(30, $this->columnLength('users', 'matric_no'));
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'ck_users_verification_pair'"));
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_users_verifier'"));
        $this->assertTrue(Schema::hasIndex('users', 'uq_users_email'));
    }

    private function assertRefused(object $migration, string $expectedReason): void
    {
        try {
            $migration->down();
            $this->fail('The rollback should have been refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('refused; the schema was NOT changed', $e->getMessage());
            $this->assertStringContainsString($expectedReason, $e->getMessage());
        }
    }

    public function test_users_rollback_with_no_blocking_data_reports_nothing(): void
    {
        $this->assertSame([], $this->migration('2026_11_17_000010_align_users_table_with_blueprint')->rollbackBlockers());
    }

    public function test_null_surname_refuses_users_rollback_and_leaves_schema_unchanged(): void
    {
        $user = User::factory()->create(['last_name' => null]);

        $this->assertRefused($this->migration('2026_11_17_000010_align_users_table_with_blueprint'), 'have no surname');

        $this->assertUsersSchemaUnchanged();
        $this->assertNull($user->fresh()->last_name, 'the row is untouched');
    }

    public function test_names_longer_than_100_characters_refuse_users_rollback(): void
    {
        $long = str_repeat('Nur', 40); // 120 characters: valid today, too long for the old column
        $user = User::factory()->create(['first_name' => $long]);

        $this->assertRefused($this->migration('2026_11_17_000010_align_users_table_with_blueprint'), 'longer than 100 characters');

        $this->assertUsersSchemaUnchanged();
        $this->assertSame($long, $user->fresh()->first_name, 'no truncation');
    }

    public function test_verification_record_refuses_users_rollback(): void
    {
        $owner = User::factory()->owner()->create();
        User::factory()->verifiedBy($owner)->create();

        $this->assertRefused($this->migration('2026_11_17_000010_align_users_table_with_blueprint'), 'record who verified the account');
        $this->assertUsersSchemaUnchanged();
    }

    public function test_long_audit_action_refuses_audit_rollback_and_leaves_schema_unchanged(): void
    {
        DB::table('audit_logs')->insert([
            'action_performed' => str_repeat('a', 80), 'target_entity' => 'system', 'timestamp' => now(),
        ]);

        $this->assertRefused($this->migration('2026_11_17_000020_align_audit_logs_table_with_blueprint'), 'action name longer than 64');

        $this->assertSame(100, $this->columnLength('audit_logs', 'action_performed'));
        $this->assertTrue(Schema::hasIndex('audit_logs', 'ix_audit_actor_time'));
    }

    public function test_create_table_rollback_refuses_to_drop_a_table_holding_records(): void
    {
        Proposal::factory()->create();

        $this->assertRefused($this->migration('2026_11_17_000100_create_proposals_table'), 'in `proposals` would be deleted');

        $this->assertTrue(Schema::hasTable('proposals'));
        $this->assertSame(1, Proposal::count());
    }
}
