<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->string('scrape_location')->nullable()->after('scrape_keyword');
            $t->string('location_label', 512)->nullable()->after('scrape_location');
            $t->string('city')->nullable()->after('location_label');
            $t->string('country', 8)->nullable()->after('city');
            $t->decimal('latitude',  10, 7)->nullable()->after('country');
            $t->decimal('longitude', 10, 7)->nullable()->after('latitude');

            $t->index('city');
            $t->index('country');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex(['city']);
            $t->dropIndex(['country']);
            $t->dropColumn(['scrape_location', 'location_label', 'city', 'country', 'latitude', 'longitude']);
        });
    }
};
