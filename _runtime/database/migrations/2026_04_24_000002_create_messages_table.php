<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('channel',   ['whatsapp', 'email', 'sms']);
            $table->enum('direction', ['out', 'in']);
            $table->string('to_addr', 255)->nullable();
            $table->string('from_addr', 255)->nullable();
            $table->string('template', 120)->nullable();
            $table->text('body')->nullable();
            $table->enum('status', ['queued', 'sent', 'failed', 'received'])->default('queued');
            $table->text('error')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'channel', 'created_at']);
            $table->index(['channel', 'direction', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
