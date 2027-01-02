<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row an agent: its switch and its SOP page. There is only the Lead agent yet.
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('mode', 20)->default('off');
            // The chat on the website answers people there, so it has a switch of its own.
            $table->boolean('site_chat')->default(true);
            $table->json('sop');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // Every SOP it had, and every turn of the switch.
        Schema::create('agent_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('what');
            $table->unsignedInteger('version');
            $table->json('sop');
            $table->timestamp('created_at');
        });

        // One case a lead. Without a lead it is a talk on the website, or a practice chat somebody made up.
        Schema::create('agent_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->unique()->constrained('leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 20)->default('asking');
            $table->string('why')->nullable();
            $table->json('state');
            // When and how the lead asked to hear from us. Null: it never did.
            $table->timestamp('agreed_at')->nullable();
            $table->string('agreed_how')->nullable();
            // A talk on the website: a random word its browser made up, and when the team was told.
            $table->string('visitor', 64)->nullable()->unique();
            $table->string('page')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamps();
            $table->index(['lead_id', 'updated_at']);
            $table->index(['reported_at', 'updated_at']);
        });

        // `out` is what the agent wrote. Nothing here is ever sent.
        Schema::create('agent_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_case_id')->constrained('agent_cases')->cascadeOnDelete();
            $table->string('way', 10);
            $table->text('text');
            // A website request carries its number, so the same one twice counts once.
            $table->string('outside_id')->nullable()->unique();
            $table->timestamp('created_at');
        });

        // By number and not by lead, so it outlives a deleted lead.
        Schema::create('contact_stops', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('how');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        // The team hears of a finished talk where it hears of new leads.
        foreach (DB::table('slack_configs')->where('channel', 'marketing')->get() as $c) {
            $events = json_decode((string) $c->events, true) ?: [];
            DB::table('slack_configs')->where('channel', 'marketing')->update(['events' => json_encode(array_values(array_unique([...$events, 'chat.finished'])))]);
        }
    }

    public function down(): void
    {
        foreach (['contact_stops', 'agent_messages', 'agent_cases', 'agent_changes', 'agents'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
