<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * schema.mysql.sql: notifications. This is the thesis/blueprint schema
 * (notification_id + user_id), NOT Laravel's stock notifiable_type/id table.
 * Written only through App\Services\NotificationService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->char('notification_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('user_id');
            $table->string('type', 100)->comment('Allowlisted event code, e.g. proposal_decided');
            $table->json('data')->comment('Minimal navigation metadata, not confidential report content');
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->primary('notification_id');
            $table->index(['user_id', 'read_at', 'created_at'], 'ix_notifications_inbox');
            $table->foreign('user_id', 'fk_notifications_user')->references('user_id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
