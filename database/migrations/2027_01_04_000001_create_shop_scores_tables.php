<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A shop's public page: numbers and counts only. No comment and nobody who wrote one is kept.
        Schema::create('shop_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('handle', 120);
            $table->unsignedBigInteger('followers')->nullable();
            $table->unsignedInteger('posts')->nullable();
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('usual_views')->nullable();
            $table->unsignedBigInteger('usual_likes')->nullable();
            $table->unsignedInteger('usual_comments')->nullable();
            // Likes and comments out of a hundred views, or out of a hundred followers where no views show.
            $table->decimal('react', 8, 2)->nullable();
            $table->unsignedSmallInteger('posts_30')->nullable();
            $table->timestamp('last_post_at')->nullable();
            // The last posts: address, day, likes, comments, views.
            $table->json('last_posts')->nullable();
            $table->json('says')->nullable();
            $table->json('problems')->nullable();
            $table->json('asks')->nullable();
            $table->unsignedInteger('comments_read')->nullable();
            $table->string('trouble', 160)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('comments_at')->nullable();
            $table->timestamps();
            $table->unique(['lead_id', 'source']);
        });

        Schema::create('shop_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->index();
            $table->json('facts');
            $table->timestamp('scored_at');
            // Told to the team in Slack, and written to by a person.
            $table->timestamp('told_at')->nullable();
            $table->timestamp('written_at')->nullable();
            $table->foreignId('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('scrape_jobs', function (Blueprint $table) {
            // null is a search for shops; numbers and comments read the pages of shops found.
            $table->string('kind', 10)->nullable()->index();
            $table->json('about')->nullable();
        });

        Schema::table('lead_search_settings', function (Blueprint $table) {
            $table->boolean('shops_on')->default(false);
        });

        // Off until an admin switches it on. Without an address of its own it goes to marketing and sales.
        DB::table('slack_configs')->insertOrIgnore([
            'channel' => 'shops', 'enabled' => false, 'webhook_url' => null, 'events' => json_encode(['shops.best']), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('slack_configs')->where('channel', 'shops')->delete();
        Schema::table('lead_search_settings', fn (Blueprint $table) => $table->dropColumn('shops_on'));
        Schema::table('scrape_jobs', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'about']);
        });
        Schema::dropIfExists('shop_scores');
        Schema::dropIfExists('shop_pages');
    }
};
