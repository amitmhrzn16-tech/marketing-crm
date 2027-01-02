<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('place', 20);
            $table->string('page_id', 30);
            $table->string('account', 200)->nullable();
            $table->text('caption')->nullable();
            $table->string('state', 20)->default('waiting');
            $table->dateTime('due_at');
            $table->dateTime('next_at')->index();
            $table->string('remote_id', 60)->nullable();
            $table->string('link', 500)->nullable();
            $table->string('word', 500)->nullable();
            $table->unsignedTinyInteger('misses')->default(0);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_posts');
    }
};
