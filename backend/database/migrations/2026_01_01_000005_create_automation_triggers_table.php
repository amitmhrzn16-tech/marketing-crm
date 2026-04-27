<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Enums\TriggerEvent;
use App\Enums\TriggerAction;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('automation_triggers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();

            $table->string('name');
            $table->boolean('is_active')->default(true);

            // EVENT — what fires the trigger
            $table->enum('event', array_column(TriggerEvent::cases(), 'value'));

            // CONDITION — matcher (e.g. from_status / to_status / keyword)
            //   { "to_status": "converted", "from_status": "qualified" }
            // MySQL JSON defaults require expression syntax; keeping this nullable
            // sidesteps version-specific DDL issues.
            $table->json('condition')->nullable();

            // ACTION — what to do
            $table->enum('action', array_column(TriggerAction::cases(), 'value'));

            // ACTION PAYLOAD — template IDs, subjects, bodies
            //   { "template": "welcome_v2", "subject": "...", "html": "..." }
            $table->json('action_payload');

            // DELAY — 0..60 minutes
            $table->unsignedTinyInteger('delay_minutes')->default(0);

            $table->unsignedInteger('fired_count')->default(0);
            $table->timestamp('last_fired_at')->nullable();

            $table->timestamps();

            $table->index(['event', 'is_active']);
        });

        Schema::create('automation_trigger_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trigger_id')->constrained('automation_triggers')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->enum('status', ['queued', 'sent', 'failed']);
            $table->text('error')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_trigger_logs');
        Schema::dropIfExists('automation_triggers');
    }
};
