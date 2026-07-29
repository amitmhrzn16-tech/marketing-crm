<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Date of birth. Only month/day matter for the dashboard reminder,
            // the year is kept so we can show the age the client is turning.
            $table->date('birthday')->nullable()->after('business_type');

            // Date the last birthday greeting went out — guards against
            // double-sending when several users open the dashboard.
            $table->date('birthday_greeted_on')->nullable()->after('birthday');

            $table->index('birthday', 'clients_birthday_index');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex('clients_birthday_index');
            $table->dropColumn(['birthday', 'birthday_greeted_on']);
        });
    }
};
