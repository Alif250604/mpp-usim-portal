<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit logs table (thesis Table 4.8).
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id('log_id');
            // Nullable so entries survive if a user record is ever removed.
            $table->foreignId('user_id')->nullable()
                ->constrained('users', 'user_id')->nullOnDelete();
            $table->string('action_performed', 64);
            $table->string('target_entity', 64)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->dateTime('timestamp')->useCurrent();
            $table->json('details')->nullable();

            $table->index(['target_entity', 'target_id']);
            $table->index('timestamp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
