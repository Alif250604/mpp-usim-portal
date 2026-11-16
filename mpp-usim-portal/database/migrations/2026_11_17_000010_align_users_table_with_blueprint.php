<?php

use App\Support\Database\CheckConstraints;
use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the Journey 1 `users` table in line with schema.mysql.sql without
 * dropping the table or its rows (see docs/database-mapping-plan.md).
 *
 * - widens name/matric columns, last_name becomes optional, email 254
 * - adds remember_token, verified_by (FK) and verified_at
 * - created_at/updated_at become DATETIME NOT NULL in UTC (the connection
 *   time zone is +00:00, so MariaDB converts existing TIMESTAMP values)
 * - backfills verified_by/verified_at from existing account_approved audit rows
 * - removes portal_id (decision 16 Nov 2026: sign in with email or matric)
 * - blueprint index names and CHECK constraints
 */
return new class extends Migration
{
    private const CHECKS = [
        'ck_users_student_matric' => "role <> 'student' OR (matric_no IS NOT NULL AND CHAR_LENGTH(TRIM(matric_no)) > 0)",
        'ck_users_verification_pair' => '(verified_by IS NULL AND verified_at IS NULL) OR (verified_by IS NOT NULL AND verified_at IS NOT NULL)',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_portal_id_unique');
            $table->dropUnique('users_matric_no_unique');
            $table->dropUnique('users_email_unique');
            $table->dropIndex('users_status_role_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('portal_id');

            $table->string('first_name', 150)->comment('Given name or full name where splitting is inappropriate')->change();
            $table->string('last_name', 150)->nullable()->change();
            $table->string('matric_no', 30)->nullable()->comment('Required for students; normalize empty values to NULL')->change();
            $table->string('email', 254)->change();
            $table->enum('role', ['student', 'admin', 'owner'])->default('student')->change();
            $table->dateTime('created_at')->useCurrent()->change();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate()->change();

            $table->string('remember_token', 100)->nullable()->after('password_hash');
            $table->unsignedBigInteger('verified_by')->nullable()->after('status');
            $table->dateTime('verified_at')->nullable()->after('verified_by');

            $table->unique('matric_no', 'uq_users_matric');
            $table->unique('email', 'uq_users_email');
            $table->index(['status', 'role', 'created_at'], 'ix_users_verification');
            $table->foreign('verified_by', 'fk_users_verifier')->references('user_id')->on('users')->restrictOnDelete();
        });

        // Backfill who verified each already-approved account (synthetic demo data at the time of writing).
        $approvals = DB::table('audit_logs')
            ->where('action_performed', 'account_approved')
            ->where('target_entity', 'users')
            ->whereNotNull('user_id')
            ->orderBy('log_id')
            ->get(['user_id', 'target_id', 'timestamp']);

        foreach ($approvals as $log) {
            DB::table('users')
                ->where('user_id', $log->target_id)
                ->whereNull('verified_by')
                ->update([
                    'verified_by' => $log->user_id,
                    // audit_logs.timestamp still holds +08:00 local time at this point.
                    'verified_at' => DB::raw("CONVERT_TZ('{$log->timestamp}', '+08:00', '+00:00')"),
                ]);
        }

        CheckConstraints::addAll('users', self::CHECKS);
    }

    /**
     * What reversing this migration would lose. The old table requires a surname, allows only
     * 100-character names and 20-character matric numbers, has no columns for verification or
     * remember-me tokens, and stores TIMESTAMP (1970-2038 only). portal_id values were already
     * removed by up() and cannot be restored by any rollback.
     *
     * @return list<string>
     */
    public function rollbackBlockers(): array
    {
        return RollbackPreflight::blockers([
            'have no surname (last_name IS NULL); the old schema requires one' => 'SELECT COUNT(*) FROM users WHERE last_name IS NULL',
            'have a first or last name longer than 100 characters' => 'SELECT COUNT(*) FROM users WHERE CHAR_LENGTH(first_name) > 100 OR CHAR_LENGTH(last_name) > 100',
            'have a matric number longer than 20 characters' => 'SELECT COUNT(*) FROM users WHERE CHAR_LENGTH(matric_no) > 20',
            'record who verified the account (verified_by/verified_at), which the old schema cannot hold' => 'SELECT COUNT(*) FROM users WHERE verified_by IS NOT NULL OR verified_at IS NOT NULL',
            'hold a remember-me token, which the old schema cannot hold' => 'SELECT COUNT(*) FROM users WHERE remember_token IS NOT NULL',
            "have created_at/updated_at outside the TIMESTAMP range (1970-01-01 to 2038-01-19)" => "SELECT COUNT(*) FROM users WHERE created_at < '1970-01-01 00:00:01' OR created_at > '2038-01-19 03:14:07' OR updated_at < '1970-01-01 00:00:01' OR updated_at > '2038-01-19 03:14:07'",
        ]);
    }

    public function down(): void
    {
        // Refuse before touching anything: MariaDB/MySQL cannot roll back DDL.
        RollbackPreflight::refuse('2026_11_17_000010_align_users_table_with_blueprint', $this->rollbackBlockers());

        CheckConstraints::dropAll('users', self::CHECKS);

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('fk_users_verifier');
            $table->dropUnique('uq_users_matric');
            $table->dropUnique('uq_users_email');
            $table->dropIndex('ix_users_verification');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['remember_token', 'verified_by', 'verified_at']);
            $table->string('portal_id', 20)->nullable()->after('matric_no');
            $table->timestamp('created_at')->nullable()->change();
            $table->timestamp('updated_at')->nullable()->change();
            $table->enum('role', ['student', 'admin', 'owner'])->change();
            $table->string('email', 255)->change();
            $table->string('matric_no', 20)->nullable()->change();
            $table->string('last_name', 100)->change();
            $table->string('first_name', 100)->change();

            $table->unique('portal_id');
            $table->unique('matric_no');
            $table->unique('email');
            $table->index(['status', 'role']);
        });
    }
};
