<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Light or dark appearance chosen in Settings (decided by the researcher, 20 Nov 2026).
 *
 * users.theme_preference is 'light' or 'dark'; NULL means "same as my device", which is also what
 * every existing account gets, so nothing is guessed. Stored on the account so the choice follows
 * the person to any phone or computer. Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme_preference', 10)->nullable()->after('profile_photo_path')
                ->comment('light or dark; NULL follows the device setting');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_20_000100_add_theme_preference_to_users', RollbackPreflight::blockers([
            'have chosen light or dark appearance (the choice would be lost)' => 'SELECT COUNT(*) FROM users WHERE theme_preference IS NOT NULL',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('theme_preference');
        });
    }
};
