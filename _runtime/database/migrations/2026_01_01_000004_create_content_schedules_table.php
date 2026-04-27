<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Enums\ContentStatus;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('content_schedules', function (Blueprint $table) {
            $table->id();

            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('media_id')->nullable()
                ->constrained('media_vault')->nullOnDelete();

            $table->date('scheduled_date');
            $table->time('scheduled_time')->nullable();

            $table->string('platform');           // tiktok|instagram|facebook|youtube
            $table->string('title');
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();

            $table->enum('status', array_column(ContentStatus::cases(), 'value'))
                ->default(ContentStatus::Planned->value);

            // Performance — populated by scraper after publish
            $table->unsignedBigInteger('actual_reach')->default(0);
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->timestamp('metrics_last_synced_at')->nullable();

            $table->timestamps();

            $table->index(['creator_id', 'scheduled_date']);
            $table->index(['platform', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_schedules');
    }
};
