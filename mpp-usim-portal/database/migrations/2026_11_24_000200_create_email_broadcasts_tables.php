<?php

use App\Support\Database\CheckConstraints;
use App\Support\Database\RollbackPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-mails the MPP sends to students about an announcement or a volunteer program (decision 30,
 * 24 Nov 2026), now or at a scheduled time.
 *
 * email_broadcasts: one row per send. scheduled -> sending -> sent, or cancelled (by an
 * administrator, or by the portal when the item is no longer available when sending starts).
 * email_broadcast_recipients: the students taken when sending starts (active, e-mail confirmed,
 * MPP e-mails on), one row each: pending -> queued -> sent | failed | skipped. Sending is spread
 * over days under a daily cap (config portal.broadcast.daily_cap) because the mail account has a
 * daily limit. Nothing is deleted; both tables are the record of what was sent to whom.
 */
return new class extends Migration
{
    private const CHECKS = [
        'ck_broadcasts_counts' => 'sent_count >= 0 AND failed_count >= 0',
        'ck_broadcasts_cancel_pair' => '(status = \'cancelled\') = (cancelled_at IS NOT NULL)',
    ];

    public function up(): void
    {
        CheckConstraints::assertSupported();

        Schema::create('email_broadcasts', function (Blueprint $table) {
            $table->id('broadcast_id');
            $table->enum('entity_type', ['announcement', 'volunteer_program']);
            $table->unsignedBigInteger('entity_id')->comment('announcements.announcement_id or volunteer_programs.program_id (application-enforced)');
            $table->enum('status', ['scheduled', 'sending', 'sent', 'cancelled'])->default('scheduled');
            $table->dateTime('scheduled_at')->comment('UTC; when sending may start');
            $table->unsignedInteger('recipients_total')->nullable()->comment('Set when sending starts');
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable()->comment('NULL when the portal cancelled it');
            $table->string('cancel_reason', 30)->nullable()->comment('by_admin or item_unavailable');
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['status', 'scheduled_at'], 'ix_broadcasts_due');
            $table->index(['entity_type', 'entity_id'], 'ix_broadcasts_entity');
            $table->foreign('created_by', 'fk_broadcasts_creator')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('cancelled_by', 'fk_broadcasts_canceller')->references('user_id')->on('users')->restrictOnDelete();
        });

        Schema::create('email_broadcast_recipients', function (Blueprint $table) {
            $table->id('recipient_id');
            $table->unsignedBigInteger('broadcast_id');
            $table->unsignedBigInteger('user_id');
            $table->enum('status', ['pending', 'queued', 'sent', 'failed', 'skipped'])->default('pending');
            $table->dateTime('queued_at')->nullable()->comment('UTC; counts towards the daily cap');
            $table->dateTime('sent_at')->nullable();

            $table->unique(['broadcast_id', 'user_id'], 'uq_broadcast_recipient');
            $table->index(['status', 'queued_at'], 'ix_broadcast_recipients_cap');
            $table->foreign('broadcast_id', 'fk_broadcast_recipients_broadcast')->references('broadcast_id')->on('email_broadcasts')->restrictOnDelete();
            $table->foreign('user_id', 'fk_broadcast_recipients_user')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('email_broadcasts', self::CHECKS);
    }

    public function down(): void
    {
        RollbackPreflight::refuseIfTablesHaveRows('2026_11_24_000200_create_email_broadcasts_tables', 'email_broadcast_recipients', 'email_broadcasts');

        Schema::dropIfExists('email_broadcast_recipients');
        Schema::dropIfExists('email_broadcasts');
    }
};
