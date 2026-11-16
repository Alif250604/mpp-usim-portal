<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Users table (thesis Table 4.2).
     *
     * Deviation recorded for Journey 1: `portal_id` is added as the login
     * identifier for MPP administrators and the System Owner, who may not
     * have a matric number. It is generated when the account is approved.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id('user_id');
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('matric_no', 20)->nullable()->unique();
            $table->string('portal_id', 20)->nullable()->unique();
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->enum('role', ['student', 'admin', 'owner']);
            $table->enum('status', ['pending', 'active', 'rejected', 'suspended'])->default('pending');
            $table->timestamps();

            $table->index(['status', 'role']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        // Never drop a table that still holds records (docs: "Rollback and recovery").
        \App\Support\Database\RollbackPreflight::refuseIfTablesHaveRows('0001_01_01_000000_create_users_table', 'users');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
