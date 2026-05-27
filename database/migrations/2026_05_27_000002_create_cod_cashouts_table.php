<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COD cashout records pushed in from the packrs-accounting system via the
 * /api/webhooks/packrs-cod-cashouts batch webhook.
 *
 * `packrs_id` is the accounting system's stable primary key for the cashout
 * and is the idempotency key — at-least-once delivery means the same row is
 * re-sent whenever its status/amounts change, so we upsert on it rather than
 * inserting duplicates.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('cod_cashouts', function (Blueprint $table) {
            $table->id();

            // Idempotency key — the accounting system's stable cashout id.
            $table->string('packrs_id', 64)->unique();

            // Matched local vendor (a Client), by case-insensitive
            // vendor_name + vendor_phone. Null when no local vendor matches.
            $table->foreignId('client_id')->nullable()
                ->constrained('clients')->nullOnDelete();

            $table->string('company_id', 64)->nullable();

            // Vendor identity as the accounting system knows it — kept even
            // when client_id is null so a later-created client can be linked.
            $table->string('vendor_name', 191)->nullable();
            $table->string('vendor_phone', 40)->nullable();
            $table->string('vendor_email', 191)->nullable();
            $table->string('vendor_type', 40)->nullable();

            $table->date('cashout_date')->nullable();          // incoming `date`

            $table->decimal('collection_amount', 14, 2)->default(0);
            $table->decimal('cashout_amount',    14, 2)->default(0);
            $table->decimal('commission',        14, 2)->default(0);
            $table->decimal('total_charges',     14, 2)->default(0);

            $table->string('payment_method', 40)->nullable();
            $table->string('reference_no', 120)->nullable();

            $table->string('status', 20)->default('pending');  // pending | completed | cancelled

            // The accounting system's own updated_at for this row (distinct
            // from our local timestamps), so we can tell how fresh the data is.
            $table->timestamp('source_updated_at')->nullable();

            $table->timestamps();

            $table->index(['vendor_name', 'vendor_phone']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cod_cashouts');
    }
};
