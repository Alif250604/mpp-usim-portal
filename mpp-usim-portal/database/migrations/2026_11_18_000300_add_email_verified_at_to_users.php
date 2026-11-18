<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-mail verification at registration (decided by the researcher, 18 Nov 2026).
 *
 * users.email_verified_at records when the account holder opened the link sent to their USIM
 * address. It is separate from verified_by/verified_at, which record the System Owner's approval.
 * Accounts that exist before this migration are treated as verified (set to their created_at),
 * so nobody already using the portal is locked out. This is an addition to the database blueprint
 * and is recorded as a deviation in docs/database-implementation-report.md.
 *
 * Password reset uses the existing Laravel table password_reset_tokens (no change here).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dateTime('email_verified_at')->nullable()->after('email')
                ->comment('When the holder confirmed the e-mail address through the emailed link');
        });

        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        // Verifications recorded after this migration (or accounts still waiting to verify)
        // would be lost or would become indistinguishable: refuse instead.
        RollbackPreflight::refuse('2026_11_18_000300_add_email_verified_at_to_users', RollbackPreflight::blockers([
            'have an e-mail verification state recorded after the migration' =>
                'SELECT COUNT(*) FROM users WHERE email_verified_at IS NULL OR email_verified_at <> created_at',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_verified_at');
        });
    }
};
