<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('assigned_to')
                ->constrained('users')->nullOnDelete();
            $table->index('created_by', 'leads_created_by_index');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('assigned_user_id')
                ->constrained('users')->nullOnDelete();
            $table->index('created_by', 'clients_created_by_index');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex('leads_created_by_index');
            $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex('clients_created_by_index');
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
