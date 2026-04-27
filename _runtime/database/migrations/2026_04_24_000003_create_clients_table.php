<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('mobile', 40);
            $table->string('email', 160);
            $table->string('address', 255)->nullable();
            $table->string('business_type', 120)->nullable();

            $table->enum('status', ['New', 'In-Progress', 'Added'])->default('New');

            $table->foreignId('assigned_user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->date('onboarding_date')->useCurrent();

            $table->decimal('total_sale_value',        14, 2)->default(0);
            $table->decimal('expected_annual_revenue', 14, 2)->default(0);
            $table->decimal('projected_sales',         14, 2)->default(0);

            $table->string('pan_number', 40)->nullable();
            $table->string('citizenship_id', 40)->nullable();
            $table->boolean('kyc_business_complete')->default(false);
            $table->boolean('kyc_personal_complete')->default(false);

            $table->timestamp('last_trigger_sent')->nullable();
            $table->string('last_trigger_type', 80)->nullable();

            $table->timestamps();

            $table->unique('email', 'clients_email_unique');
            $table->unique('mobile', 'clients_mobile_unique');
            $table->index(['status', 'assigned_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
