<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review finding 3 (17 Nov 2026): explicit revision counters to prevent lost updates.
 *
 * - announcements: conflict detection used updated_at, whose precision is one second, so two
 *   edits within the same second could both pass.
 * - e_aduan: conflict detection compared status only, so an older form could overwrite a
 *   priority-only change.
 *
 * Each edit form carries the revision it loaded; the service compares it under the row lock
 * and adds 1 on every saved change. Existing rows start at revision 1. This is an addition to
 * the database blueprint (schema.mysql.sql has no such column) and is recorded as a deviation
 * in docs/database-implementation-report.md.
 *
 * Rollback drops only the counters (no business data); the safeguard returns to the previous,
 * weaker conflict checks, so roll back only together with the matching code.
 */
return new class extends Migration
{
    private const CHECKS = [
        'announcements' => ['ck_announcements_revision' => 'revision >= 1'],
        'e_aduan' => ['ck_aduan_revision' => 'revision >= 1'],
    ];

    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1)->after('expires_at')
                ->comment('Optimistic-lock counter: +1 on every saved edit');
        });
        Schema::table('e_aduan', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1)->after('status')
                ->comment('Optimistic-lock counter: +1 on every saved status/priority change');
        });

        foreach (self::CHECKS as $table => $checks) {
            CheckConstraints::addAll($table, $checks);
        }
    }

    public function down(): void
    {
        foreach (self::CHECKS as $table => $checks) {
            CheckConstraints::dropAll($table, $checks);
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('revision'));
        }
    }
};
