<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the studio computer found when it checked the finished video: points, what it put right, and what is left. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', fn (Blueprint $table) => $table->json('review')->nullable());
    }

    public function down(): void
    {
        Schema::table('videos', fn (Blueprint $table) => $table->dropColumn('review'));
    }
};
