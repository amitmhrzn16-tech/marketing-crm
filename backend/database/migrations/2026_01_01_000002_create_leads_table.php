<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Enums\LeadStatus;
use App\Enums\ParcelSyncMode;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();

            $table->string('source')->nullable();                 // tiktok|instagram|facebook|maps|manual
            $table->string('source_handle')->nullable();          // @username, profile URL, place_id
            $table->string('scrape_keyword')->nullable();
            $table->json('raw_scraped_payload')->nullable();

            $table->enum('status', array_column(LeadStatus::cases(), 'value'))
                ->default(LeadStatus::New->value);

            $table->foreignId('assigned_to')->nullable()
                ->constrained('users')->nullOnDelete();

            // Logistics — dual-mode
            $table->enum('parcel_sync_mode', array_column(ParcelSyncMode::cases(), 'value'))
                ->default(ParcelSyncMode::Manual->value);
            $table->unsignedInteger('total_parcels')->default(0);
            $table->decimal('revenue_earned', 12, 2)->default(0);
            $table->decimal('retention_cost', 12, 2)->default(0); // ads + gifts
            $table->string('logistics_external_id')->nullable();
            $table->timestamp('parcel_last_synced_at')->nullable();
            $table->string('parcel_last_sync_error')->nullable();

            $table->timestamp('converted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Duplication guard — unique where values exist.
            // MySQL treats multiple NULLs as distinct, so we can safely enforce uniqueness
            // and still allow many rows without email/phone.
            $table->unique('email', 'leads_email_unique');
            $table->unique('phone', 'leads_phone_unique');

            $table->index(['status', 'assigned_to']);
            $table->index(['source', 'scrape_keyword']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
