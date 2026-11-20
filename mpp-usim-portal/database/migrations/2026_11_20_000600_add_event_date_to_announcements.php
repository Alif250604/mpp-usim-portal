<?php

use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar (decided by the researcher, 20 Nov 2026): an announcement can name the day of its event.
 *
 * announcements.event_date is optional; only announcements with one appear on the calendar. Existing
 * announcements keep NULL, so nothing is guessed. Recorded in docs/database-implementation-report.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->date('event_date')->nullable()->after('expires_at')->comment('Optional day of the event, shown on the calendar');
            $table->index('event_date', 'ix_announcements_event_date');
        });
    }

    public function down(): void
    {
        RollbackPreflight::refuse('2026_11_20_000600_add_event_date_to_announcements', RollbackPreflight::blockers([
            'have an event date (it would be lost)' => 'SELECT COUNT(*) FROM announcements WHERE event_date IS NOT NULL',
        ]));

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex('ix_announcements_event_date');
            $table->dropColumn('event_date');
        });
    }
};
