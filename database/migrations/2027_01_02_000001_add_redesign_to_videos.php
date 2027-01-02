<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Own videos that are redesigned, the style somebody chose, and thumbnails. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->json('settings')->nullable();          // the chosen style, captions and music
            $table->json('file')->nullable();              // name and size of the person's own video
            $table->json('covers')->nullable();            // the thumbnails: id, words, why
            $table->string('cover', 20)->nullable();       // the one that was chosen
        });
        Schema::table('studio_tasks', function (Blueprint $table) {
            $table->foreignId('video_id')->nullable()->constrained('videos')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('studio_tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('video_id'));
        Schema::table('videos', fn (Blueprint $table) => $table->dropColumn(['settings', 'file', 'covers', 'cover']));
    }
};
