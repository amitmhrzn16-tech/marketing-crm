<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('handle')->unique();
            $t->string('kind', 16)->default('competitor'); // own | competitor
            $t->string('full_name')->nullable();
            $t->text('biography')->nullable();
            $t->string('profile_pic_url', 1024)->nullable();
            $t->boolean('is_verified')->default(false);
            $t->unsignedBigInteger('followers')->nullable();
            $t->unsignedBigInteger('follows')->nullable();
            $t->unsignedBigInteger('posts_count')->nullable();
            $t->timestamp('last_synced_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();

            $t->index('kind');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_profiles');
    }
};
