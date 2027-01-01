<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Follow-ups to vendors that stopped or send less. Starts off: this sends nothing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_settings', function (Blueprint $table) {
            $table->id();
            // off: nothing happens. practice: what would go is written down. live: accounting is asked to send it.
            $table->string('mode', 10)->default('off');
            // Vendors with fewer parcels than this, ever, aren't followed.
            $table->unsignedSmallInteger('least_parcels')->default(20);
            // One that stopped longer ago than this is history.
            $table->unsignedSmallInteger('stopped_within')->default(180);
            $table->unsignedSmallInteger('day_limit')->default(20);
            // The most messages may cost in a calendar month, in rupees. Live needs it.
            $table->unsignedInteger('month_limit')->nullable();
            // What one costs, as typed by an admin from WhatsApp's own price list.
            $table->decimal('message_cost', 8, 2)->default(11);
            // For the cost of keeping a vendor. Empty until somebody types them.
            $table->unsignedInteger('plan_cost')->nullable();
            $table->unsignedInteger('staff_hour_cost')->nullable();
            $table->unsignedSmallInteger('staff_minutes')->nullable();
            // Accounting's last answer: its mode, the words, who said stop.
            $table->json('setup')->nullable();
            $table->timestamp('setup_at')->nullable();
            $table->string('problem', 500)->nullable();
            $table->timestamp('ran_at')->nullable();
            $table->timestamps();
        });

        // Who agreed to get them, when, and how somebody knows. By the vendor's DMS name, as its parcels are.
        Schema::create('vendor_consents', function (Blueprint $table) {
            $table->id();
            $table->string('name_key')->unique();
            $table->string('name');
            $table->string('how', 20);
            $table->date('agreed_on');
            $table->foreignId('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            // Accounting sends one of these once, however often it is asked.
            $table->uuid('ref')->unique();
            $table->string('name_key')->index();
            $table->string('name');
            // stopped | falling
            $table->string('reason', 10);
            $table->unsignedTinyInteger('step');
            // The day its first message was due, which ties the messages of one round together.
            $table->date('round');
            $table->string('template', 40);
            // practice | asked | sent | delivered | read | held | skipped | failed
            $table->string('status', 10);
            $table->string('note')->nullable();
            $table->decimal('cost', 8, 2)->default(0);
            // Parcels in the 30 days before the message, and the day of the first one after it.
            $table->unsignedInteger('month_then')->default(0);
            $table->date('last_then')->nullable();
            $table->date('came_back_on')->nullable();
            $table->timestamps();
            $table->unique(['name_key', 'round', 'step', 'status'], 'follow_ups_once');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('vendor_consents');
        Schema::dropIfExists('follow_up_settings');
    }
};
