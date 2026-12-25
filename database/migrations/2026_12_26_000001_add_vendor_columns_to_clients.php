<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the DMS wants of a vendor that a client did not hold, and how far the
 * client is on its way there. vendor_state stays null on every client that is
 * here already: those keep syncing with accounting as they always did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('owner_first_name', 80)->nullable();
            $table->string('owner_last_name', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('branch', 80)->nullable();
            $table->string('vendor_state', 20)->nullable()->index();
            $table->json('vendor_steps')->nullable();
            $table->string('vendor_note', 500)->nullable();
            $table->foreignId('vendor_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('vendor_approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_approved_by');
            $table->dropIndex(['vendor_state']);
            $table->dropColumn(['owner_first_name', 'owner_last_name', 'city', 'branch', 'vendor_state', 'vendor_steps',
                'vendor_note', 'vendor_approved_at']);
        });
    }
};
