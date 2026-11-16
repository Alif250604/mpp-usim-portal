<?php

use App\Support\Database\CheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: volunteer_programs */
return new class extends Migration
{
    private const CHECKS = [
        'ck_programs_slots' => 'slots > 0',
        'ck_programs_deadline' => 'deadline <= event_date',
    ];

    public function up(): void
    {
        Schema::create('volunteer_programs', function (Blueprint $table) {
            $table->id('program_id');
            $table->unsignedBigInteger('created_by');
            $table->string('title', 255);
            $table->text('description');
            $table->string('venue', 255);
            $table->date('event_date');
            $table->unsignedInteger('slots');
            $table->date('deadline')->comment('Inclusive campus date in Asia/Kuala_Lumpur');
            $table->enum('status', ['open', 'closed', 'completed'])->default('open');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['status', 'event_date'], 'ix_programs_listing');
            $table->index('created_by', 'ix_programs_creator');
            $table->foreign('created_by', 'fk_programs_creator')->references('user_id')->on('users')->restrictOnDelete();
        });

        CheckConstraints::addAll('volunteer_programs', self::CHECKS);
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000600_create_volunteer_programs_table', 'volunteer_programs');
        Schema::dropIfExists('volunteer_programs');
    }
};
