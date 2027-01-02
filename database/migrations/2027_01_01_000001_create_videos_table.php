<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Videos somebody asks for here. The studio computer makes them and sends them back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->string('kind', 20);
            $table->string('look', 20);
            $table->string('voice', 20);
            $table->string('language', 5);
            $table->unsignedSmallInteger('seconds');
            $table->text('idea');
            $table->string('state', 20)->default('waiting')->index();
            $table->unsignedTinyInteger('percent')->default(0);
            $table->string('word', 300)->nullable();       // what the studio computer last said
            $table->text('wish')->nullable();              // what to change, from whoever checked it
            $table->json('score')->nullable();             // one to five for each part of the check
            $table->unsignedSmallInteger('tries')->default(0);
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamp('heard_at')->nullable();
            $table->timestamp('made_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('video_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained('videos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('round');          // which version of the video it is about
            $table->unsignedSmallInteger('at_seconds');
            $table->string('about', 20);
            $table->string('body', 500);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_notes');
        Schema::dropIfExists('videos');
    }
};
