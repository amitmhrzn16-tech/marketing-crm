<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row: Apify's key, the most to spend in a month, and the switch.
        Schema::create('lead_search_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('on')->default(false);
            $table->text('apify_key')->nullable();
            $table->decimal('month_limit_usd', 8, 2)->nullable();
            $table->timestamps();
        });

        // A search that comes round by itself.
        Schema::create('lead_searches', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('keyword', 120);
            $table->string('location', 120);
            $table->unsignedSmallInteger('count')->default(20);
            $table->string('every', 10)->default('week');
            $table->boolean('on')->default(true);
            $table->timestamp('next_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('scrape_jobs', function (Blueprint $table) {
            $table->foreignId('lead_search_id')->nullable()->constrained('lead_searches')->nullOnDelete();
            $table->string('run_id', 60)->nullable()->index();
            $table->unsignedSmallInteger('count')->nullable();
            // The most Apify may charge, and what it did. Until that is known the most counts.
            $table->decimal('max_usd', 8, 4)->nullable();
            $table->decimal('spent_usd', 8, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('scrape_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_search_id');
            $table->dropColumn(['run_id', 'count', 'max_usd', 'spent_usd']);
        });
        Schema::dropIfExists('lead_searches');
        Schema::dropIfExists('lead_search_settings');
    }
};
