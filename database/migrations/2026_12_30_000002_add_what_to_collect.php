<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['lead_searches', 'scrape_jobs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('wants')->nullable());
        }
        Schema::table('leads', function (Blueprint $table) {
            $table->json('site_wants')->nullable();
            $table->json('site_facts')->nullable();
            $table->timestamp('site_asked_at')->nullable()->index();
            $table->timestamp('site_read_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['lead_searches', 'scrape_jobs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('wants'));
        }
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['site_asked_at']);
            $table->dropColumn(['site_wants', 'site_facts', 'site_asked_at', 'site_read_at']);
        });
    }
};
