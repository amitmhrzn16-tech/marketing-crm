<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every vendor the DMS knows, with its last parcel, as accounting read it. vendor_figures
        // has only those with a parcel this month, so who stopped long ago is not in there.
        Schema::create('vendor_activity', function (Blueprint $table) {
            $table->id();
            $table->string('name_key')->unique();
            $table->string('name');
            $table->string('phone', 10)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            // Null: it never sent one.
            $table->date('last_parcel_on')->nullable();
            // Parcels made in the last 7 days, the last 30, the 30 before those, and ever.
            $table->unsignedInteger('week')->default(0);
            $table->unsignedInteger('month')->default(0);
            $table->unsignedInteger('before')->default(0);
            $table->unsignedInteger('ever')->default(0);
            $table->decimal('charges_ever', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('vendor_care', function (Blueprint $table) {
            // The day the figures go up to. Days without a parcel are counted to here, never to today,
            // so a reading that failed doesn't make anybody look idle.
            $table->date('activity_to')->nullable();
            $table->timestamp('activity_read_at')->nullable();
            $table->string('activity_problem', 500)->nullable();
            // Days without a parcel, parcels in 30 days, and percent fewer than the 30 days before.
            $table->unsignedSmallInteger('stopped_after')->default(30);
            $table->unsignedSmallInteger('low_under')->default(10);
            $table->unsignedSmallInteger('falling_by')->default(30);
        });
    }

    public function down(): void
    {
        Schema::table('vendor_care', fn (Blueprint $table) => $table->dropColumn(['activity_to', 'activity_read_at', 'activity_problem', 'stopped_after', 'low_under', 'falling_by']));
        Schema::dropIfExists('vendor_activity');
    }
};
