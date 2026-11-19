<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Students give their faculty (decided by the researcher, 19 Nov 2026).
 *
 * users.faculty holds a code from App\Support\Faculty (for example FST). It is NULL for
 * accounts created before this change, for the System Owner and, optionally, for MPP
 * administrators. Existing students are not guessed: they choose their faculty the next
 * time they sign in. This is an addition to the database blueprint and is recorded as a
 * deviation in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('faculty', 10)->nullable()->after('matric_no')
                ->comment('Faculty or centre code, see App\Support\Faculty');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_19_000200_add_faculty_to_users', RollbackPreflight::blockers([
            'have a faculty recorded (it would be lost)' =>
                'SELECT COUNT(*) FROM users WHERE faculty IS NOT NULL',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('faculty');
        });
    }
};
