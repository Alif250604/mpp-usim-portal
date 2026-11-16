<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings `audit_logs` in line with schema.mysql.sql without losing rows:
 * - FK to users becomes ON DELETE RESTRICT (was SET NULL)
 * - action_performed/target_entity widen to 100; target_entity becomes NOT NULL
 * - existing target_entity 'users' becomes the alias 'user'
 * - existing timestamps (written in +08:00 local time) are converted to UTC
 * - blueprint index names
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('audit_logs')->where('target_entity', 'users')->update(['target_entity' => 'user']);
        DB::table('audit_logs')->whereNull('target_entity')->update(['target_entity' => 'system']);
        DB::table('audit_logs')->update(['timestamp' => DB::raw("CONVERT_TZ(`timestamp`, '+08:00', '+00:00')")]);

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('audit_logs_user_id_foreign');
            $table->dropIndex('audit_logs_target_entity_target_id_index');
            $table->dropIndex('audit_logs_timestamp_index');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('action_performed', 100)->change();
            $table->string('target_entity', 100)->change();
        });

        DB::statement("ALTER TABLE `audit_logs` MODIFY `details` JSON NULL COMMENT 'Allowlisted status/version metadata only; no passwords, tokens or complaint text'");
        DB::statement("ALTER TABLE `audit_logs` MODIFY `user_id` BIGINT UNSIGNED NULL COMMENT 'NULL only for genuine system or unauthenticated events'");

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['user_id', 'timestamp'], 'ix_audit_actor_time');
            $table->index(['target_entity', 'target_id', 'timestamp'], 'ix_audit_target_time');
            $table->index('timestamp', 'ix_audit_time');
            $table->foreign('user_id', 'fk_audit_user')->references('user_id')->on('users')->restrictOnDelete();
        });

        // The old single-column FK index is redundant (ix_audit_actor_time leads with user_id).
        // MariaDB may already have removed it while re-creating the foreign key.
        if (Schema::hasIndex('audit_logs', 'audit_logs_user_id_foreign')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex('audit_logs_user_id_foreign');
            });
        }
    }

    /**
     * What reversing this migration would lose: the old columns hold only 64 characters.
     * (Not data loss, but not a perfect reversal either: rows whose target_entity was NULL
     * became 'system' in up() and stay 'system'; the original NULLs cannot be told apart.)
     *
     * @return list<string>
     */
    public function rollbackBlockers(): array
    {
        return RollbackPreflight::blockers([
            'have an action name longer than 64 characters' => 'SELECT COUNT(*) FROM audit_logs WHERE CHAR_LENGTH(action_performed) > 64',
            'have a target entity longer than 64 characters' => 'SELECT COUNT(*) FROM audit_logs WHERE CHAR_LENGTH(target_entity) > 64',
        ]);
    }

    public function down(): void
    {
        // Refuse before touching anything: MariaDB/MySQL cannot roll back DDL.
        RollbackPreflight::refuse('2026_11_17_000020_align_audit_logs_table_with_blueprint', $this->rollbackBlockers());

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('fk_audit_user');
            $table->dropIndex('ix_audit_actor_time');
            $table->dropIndex('ix_audit_target_time');
            $table->dropIndex('ix_audit_time');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('action_performed', 64)->change();
            $table->string('target_entity', 64)->nullable()->change();
            $table->index(['target_entity', 'target_id']);
            $table->index('timestamp');
            $table->foreign('user_id')->references('user_id')->on('users')->nullOnDelete();
        });

        DB::table('audit_logs')->update(['timestamp' => DB::raw("CONVERT_TZ(`timestamp`, '+00:00', '+08:00')")]);
        DB::table('audit_logs')->where('target_entity', 'user')->update(['target_entity' => 'users']);
    }
};
