<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three wrong passwords lock the account until its password is reset (decided by the researcher, 20 Nov 2026).
 *
 * users.failed_login_attempts counts wrong passwords in a row. A correct sign-in sets it back to 0; at 3 the
 * account is locked and only a password reset (which sets it to 0) unlocks it. Existing accounts start at 0.
 * Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('failed_login_attempts')->default(0)->after('password_hash')
                ->comment('Wrong passwords in a row; 3 locks the account until the password is reset');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_20_000500_add_failed_login_attempts_to_users', RollbackPreflight::blockers([
            'are locked after 3 wrong passwords (rolling back would unlock them)' => 'SELECT COUNT(*) FROM users WHERE failed_login_attempts >= 3',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('failed_login_attempts');
        });
    }
};
