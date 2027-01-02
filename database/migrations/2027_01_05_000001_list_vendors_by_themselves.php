<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vendors the DMS has and marketing hasn't become clients here. Off until an admin has seen who they are. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // 'dms': listed by itself. Null: somebody typed, imported or won it.
            $table->string('added_from', 20)->nullable()->index();
        });
        Schema::table('vendor_care', function (Blueprint $table) {
            $table->boolean('list_on')->default(false);
            // Only vendors with a parcel in so many days.
            $table->unsignedSmallInteger('list_within')->default(180);
            $table->timestamp('listed_at')->nullable();
            $table->string('list_problem', 500)->nullable();
        });
        // What was settled about one name in the DMS, so nobody is asked twice and a deleted client doesn't come back.
        Schema::create('vendor_links', function (Blueprint $table) {
            $table->id();
            $table->string('name_key')->unique();
            $table->string('name');
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            // listed: made here by itself. same: a person said it is this client. own: a person said it is a shop of its own. out: leave it out.
            $table->string('state', 10);
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_links');
        Schema::table('vendor_care', fn (Blueprint $table) => $table->dropColumn(['list_on', 'list_within', 'listed_at', 'list_problem']));
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['added_from']);
            $table->dropColumn('added_from');
        });
    }
};
