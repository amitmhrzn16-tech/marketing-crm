<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A staff member's "on duty" window, opened/closed from the mobile app.
        Schema::create('duty_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'started_at']);
        });

        // GPS breadcrumbs recorded while a duty session is open.
        Schema::create('location_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('duty_session_id')->nullable()->constrained('duty_sessions')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy')->nullable();
            $table->dateTime('recorded_at');
            $table->timestamps();

            $table->index(['user_id', 'recorded_at']);
            $table->index(['duty_session_id', 'recorded_at']);
        });

        // A client visit: GPS-verified check-in/out, notes, outcome, follow-up.
        Schema::create('client_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('duty_session_id')->nullable()->constrained('duty_sessions')->nullOnDelete();
            $table->dateTime('checkin_at');
            $table->dateTime('checkout_at')->nullable();
            $table->decimal('checkin_latitude', 10, 7)->nullable();
            $table->decimal('checkin_longitude', 10, 7)->nullable();
            $table->decimal('checkout_latitude', 10, 7)->nullable();
            $table->decimal('checkout_longitude', 10, 7)->nullable();
            // Straight-line distance between check-in point and the client's
            // saved pin, so far-from-client check-ins can be flagged.
            $table->unsignedInteger('distance_from_client_m')->nullable();
            $table->text('notes')->nullable();
            $table->string('outcome', 40)->nullable();
            $table->date('next_follow_up_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'checkin_at']);
            $table->index(['user_id', 'checkin_at']);
        });

        // Photos captured during a visit (storefront, signed docs, ...).
        Schema::create('visit_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_visit_id')->constrained('client_visits')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('path', 512);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
        });

        // Client map pin — set from the staff GPS at the first verified
        // check-in (see ClientVisitController::checkin).
        Schema::table('clients', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->dateTime('geo_updated_at')->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'geo_updated_at']);
        });
        Schema::dropIfExists('visit_photos');
        Schema::dropIfExists('client_visits');
        Schema::dropIfExists('location_pings');
        Schema::dropIfExists('duty_sessions');
    }
};
