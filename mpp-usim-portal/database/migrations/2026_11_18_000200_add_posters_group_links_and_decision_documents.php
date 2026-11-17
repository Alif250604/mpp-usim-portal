<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature requests decided by the researcher (17 Nov 2026, after the phone walkthrough):
 *
 * - Volunteer programs and announcements can carry a poster image. The image is an ordinary
 *   private attachment (entity_type 'volunteer_program' / 'announcement'); the parent row points
 *   at the CURRENT poster through poster_attachment_id. Replacing or removing a poster only moves
 *   that pointer: attachment rows and stored files stay append-only.
 * - Volunteer programs can carry a message and a WhatsApp group link that only registered
 *   volunteers see (group_link, registered_message).
 * - An MPP administrator can attach the signed approval document to an APPROVED proposal
 *   decision (entity_type 'proposal_review'; the review row itself stays append-only).
 *
 * This extends the database blueprint (schema.mysql.sql) and is recorded as a deviation in
 * docs/database-implementation-report.md. It only adds columns and ENUM values; no existing
 * data changes.
 */
return new class extends Migration
{
    private const OLD_TYPES = ['proposal', 'e_aduan', 'letterhead_request'];

    private const NEW_TYPES = ['volunteer_program', 'announcement', 'proposal_review'];

    public function up(): void
    {
        $this->setEntityTypes([...self::OLD_TYPES, ...self::NEW_TYPES]);

        Schema::table('volunteer_programs', function (Blueprint $table) {
            $table->unsignedBigInteger('poster_attachment_id')->nullable()->after('status')
                ->comment('Current poster (attachments row); NULL = no poster');
            $table->string('group_link', 255)->nullable()->after('poster_attachment_id')
                ->comment('WhatsApp group invite link, shown only to registered volunteers');
            $table->text('registered_message')->nullable()->after('group_link')
                ->comment('Message shown only to registered volunteers');
            $table->foreign('poster_attachment_id', 'fk_programs_poster')->references('attachment_id')->on('attachments')->restrictOnDelete();
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->unsignedBigInteger('poster_attachment_id')->nullable()->after('content')
                ->comment('Current poster (attachments row); NULL = no poster');
            $table->foreign('poster_attachment_id', 'fk_announcements_poster')->references('attachment_id')->on('attachments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Never lose a stored file's record: refuse while any row uses the new parent types.
        $used = DB::table('attachments')->whereIn('entity_type', self::NEW_TYPES)->exists();
        if ($used) {
            throw new RuntimeException('Rollback refused: attachments of the new types (posters, approval documents) exist. '
                .'Keep this migration, or move those records first.');
        }

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropForeign('fk_announcements_poster');
            $table->dropColumn('poster_attachment_id');
        });

        Schema::table('volunteer_programs', function (Blueprint $table) {
            $table->dropForeign('fk_programs_poster');
            $table->dropColumn(['poster_attachment_id', 'group_link', 'registered_message']);
        });

        $this->setEntityTypes(self::OLD_TYPES);
    }

    private function setEntityTypes(array $types): void
    {
        $list = implode(', ', array_map(fn ($t) => DB::getPdo()->quote($t), $types));

        DB::statement("ALTER TABLE attachments MODIFY entity_type ENUM({$list}) NOT NULL");
    }
};
