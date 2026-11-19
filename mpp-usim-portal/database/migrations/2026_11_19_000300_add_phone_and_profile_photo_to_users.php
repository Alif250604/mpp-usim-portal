<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Full student biodata (decided by the researcher, 19 Nov 2026): a phone number, required for
 * students, and an optional profile picture.
 *
 * users.phone_no holds a normalised Malaysian mobile number (for example 0123456789). It is NULL
 * for accounts made before this change: existing students add it at their next sign-in.
 * users.profile_photo_path is a server-generated path on the private disk (never a public URL,
 * never the uploaded file name). Both are cleared when a student deletes their account. This is
 * an addition to the database blueprint and is recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_no', 20)->nullable()->after('faculty')
                ->comment('Normalised Malaysian mobile number; required for students');
            $table->string('profile_photo_path', 255)->nullable()->after('phone_no')
                ->comment('Private-disk path of the optional profile picture');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_19_000300_add_phone_and_profile_photo_to_users', RollbackPreflight::blockers([
            'have a phone number recorded (it would be lost)' => 'SELECT COUNT(*) FROM users WHERE phone_no IS NOT NULL',
            'have a profile picture (the link to the stored file would be lost)' => 'SELECT COUNT(*) FROM users WHERE profile_photo_path IS NOT NULL',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone_no', 'profile_photo_path']);
        });
    }
};
