<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->unsignedTinyInteger('fit_score')->nullable()->index();
            $table->json('fit_facts')->nullable();
            $table->timestamp('fit_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['fit_score']);
            $table->dropColumn(['fit_score', 'fit_facts', 'fit_at']);
        });
    }
};
