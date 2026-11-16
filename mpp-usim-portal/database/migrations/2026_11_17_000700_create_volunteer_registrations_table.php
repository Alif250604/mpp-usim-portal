<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: volunteer_registrations (one row per student/program pair) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('volunteer_registrations', function (Blueprint $table) {
            $table->id('registration_id');
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('user_id');
            $table->enum('status', ['registered', 'cancelled', 'attended'])->default('registered');
            $table->dateTime('registered_at');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['program_id', 'user_id'], 'uq_registration_student_program');
            $table->index(['program_id', 'status'], 'ix_registrations_capacity');
            $table->index(['user_id', 'registered_at'], 'ix_registrations_student');
            $table->foreign('program_id', 'fk_registrations_program')->references('program_id')->on('volunteer_programs')->restrictOnDelete();
            $table->foreign('user_id', 'fk_registrations_user')->references('user_id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('2026_11_17_000700_create_volunteer_registrations_table', 'volunteer_registrations');
        Schema::dropIfExists('volunteer_registrations');
    }
};
