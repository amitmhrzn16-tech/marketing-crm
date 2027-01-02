<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Writing and looking that the studio computer does: ideas, scripts, captions and the study of a video. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->json('ask');                              // what the person filled in
            $table->string('state', 20)->default('waiting')->index(); // waiting, working, done, failed
            $table->string('word', 300)->nullable();
            $table->json('answer')->nullable();               // parts to read, and the pages they rest on
            $table->timestamp('heard_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_tasks');
    }
};
