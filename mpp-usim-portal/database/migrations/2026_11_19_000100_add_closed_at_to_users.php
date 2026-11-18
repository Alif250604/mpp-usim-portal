<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Students can delete their own account (decided by the researcher, 19 Nov 2026).
 *
 * "Delete" closes and anonymises the account instead of removing the row: the student's
 * proposals, reports, letterheads, registrations and audit history are kept for the MPP
 * (records must be preserved). users.closed_at records when the student did this; the
 * account is also suspended and its identifiers replaced, so it can never sign in or be
 * reactivated. This is an addition to the database blueprint and is recorded as a deviation
 * in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dateTime('closed_at')->nullable()->after('verified_at')
                ->comment('When the holder deleted (closed and anonymised) their own account');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_19_000100_add_closed_at_to_users', RollbackPreflight::blockers([
            'are accounts deleted by their holder (the record of that would be lost)' =>
                'SELECT COUNT(*) FROM users WHERE closed_at IS NOT NULL',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
    }
};
