<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Keys typed on Connections, Claude's connectors, and the news for the support system. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('links', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40)->unique();
            $t->text('secrets')->nullable(); // encrypted
            $t->json('settings')->nullable();
            $t->boolean('on')->default(false);
            $t->timestamp('checked_at')->nullable();
            $t->string('problem', 300)->nullable();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('claude_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->char('token_hash', 64)->unique();
            $t->boolean('may_change')->default(false);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('claude_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('claude_link_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('tool', 60);
            $t->string('what', 300);
            $t->timestamps();
        });
        Schema::create('support_notices', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('event', 40);
            $t->string('same', 120)->nullable()->index();
            $t->json('body');
            $t->unsignedTinyInteger('tries')->default(0);
            $t->timestamp('next_at')->nullable()->index();
            $t->timestamp('sent_at')->nullable();
            $t->string('problem', 300)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['support_notices', 'claude_changes', 'claude_links', 'links'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
