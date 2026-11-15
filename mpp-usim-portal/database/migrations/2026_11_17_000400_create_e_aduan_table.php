<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** schema.mysql.sql: e_aduan (private complaint/feedback reports) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('e_aduan', function (Blueprint $table) {
            $table->id('complaint_id');
            $table->unsignedBigInteger('user_id');
            $table->string('title', 255);
            $table->text('description');
            $table->string('category', 100);
            $table->string('location', 255)->nullable();
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->enum('status', ['open', 'in_progress', 'resolved', 'closed'])->default('open');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['user_id', 'created_at'], 'ix_aduan_owner');
            $table->index(['status', 'priority', 'created_at'], 'ix_aduan_queue');
            $table->foreign('user_id', 'fk_aduan_user')->references('user_id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('e_aduan');
    }
};
