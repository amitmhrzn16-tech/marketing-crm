<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->enum('priority', ['Low', 'Medium', 'High', 'Urgent'])
                ->default('Medium')
                ->after('status');
            $table->index(['priority', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['priority', 'status']);
            $table->dropColumn('priority');
        });
    }
};
