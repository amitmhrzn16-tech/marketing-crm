<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Admin-set targets (reach / conversions) per creator per day/platform.
        Schema::create('daily_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('set_by')->constrained('users')->cascadeOnDelete();

            $table->date('target_date');
            $table->string('platform');

            $table->unsignedBigInteger('target_reach')->default(0);
            $table->unsignedInteger('target_posts')->default(0);
            $table->unsignedInteger('target_conversions')->default(0);

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['creator_id', 'target_date', 'platform'], 'daily_targets_unique');
        });

        // Auto-generated daily to-do list for creators (driven by schedules + targets).
        Schema::create('creator_todos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()
                ->constrained('content_schedules')->nullOnDelete();
            $table->date('todo_date');
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->index(['creator_id', 'todo_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_todos');
        Schema::dropIfExists('daily_targets');
    }
};
