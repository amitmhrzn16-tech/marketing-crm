<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the DMS's Add User form asks beside what a client had, and one row per
 * vendor for its KYC, COD days and bank. bank and kyc are encrypted, and so is
 * the picture of the document, which lies outside the public folder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('owner_middle_name', 80)->nullable();
            $table->string('other_phone', 40)->nullable();
            $table->string('postal_code', 20)->nullable();
        });
        Schema::create('vendor_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained('clients')->cascadeOnDelete();
            $table->json('cod_days')->nullable();
            $table->text('bank')->nullable();
            $table->text('kyc')->nullable();
            // to check, back or checked. Null: nothing typed yet.
            $table->string('kyc_state', 20)->nullable();
            // Seven days after a new vendor was added. Null for one from before.
            $table->date('kyc_due_on')->nullable()->index();
            $table->string('kyc_note', 300)->nullable();
            $table->string('kyc_file')->nullable();
            $table->string('kyc_file_type', 80)->nullable();
            $table->foreignId('kyc_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('kyc_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('kyc_checked_at')->nullable();
            // Accounting's word for it on its way into the DMS. Null: not handed over.
            $table->string('kyc_sent', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_details');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['owner_middle_name', 'other_phone', 'postal_code']));
    }
};
