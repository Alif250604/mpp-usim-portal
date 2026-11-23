<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Students choose whether they receive the announcement and volunteer-program e-mails the MPP
 * sends (decision 30, 24 Nov 2026). On by default; turned off in Settings or from the link in
 * every such e-mail. Status e-mails about a student's own records are not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('broadcast_emails')->default(true)->after('theme_preference')
                ->comment('Receive MPP announcement and volunteer-program e-mails (students can turn this off)');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_24_000100_add_broadcast_emails_to_users', RollbackPreflight::blockers([
            'have turned the MPP e-mails off (their choice would be lost)' => 'SELECT COUNT(*) FROM users WHERE broadcast_emails = 0',
        ]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('broadcast_emails');
        });
    }
};
