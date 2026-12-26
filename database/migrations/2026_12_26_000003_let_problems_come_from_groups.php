<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Problems raised in a vendor's WhatsApp group come through accounting, for vendors that may not be clients here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_problems', function (Blueprint $table) {
            $table->unsignedBigInteger('client_id')->nullable()->change();
            $table->unsignedBigInteger('message_id')->nullable()->change();
            $table->string('outside_id', 60)->nullable()->unique();
            $table->string('name_key')->nullable()->index();
            $table->unsignedSmallInteger('times')->default(1);
            $table->json('parcels')->nullable();
        });
        Schema::table('vendor_care', function (Blueprint $table) {
            $table->timestamp('groups_read_at')->nullable();
            $table->json('groups_without_a_vendor')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('vendor_problems')->whereNull('message_id')->delete();
        Schema::table('vendor_problems', function (Blueprint $table) {
            $table->dropUnique(['outside_id']);
            $table->dropIndex(['name_key']);
            $table->dropColumn(['outside_id', 'name_key', 'times', 'parcels']);
        });
        Schema::table('vendor_care', fn (Blueprint $table) => $table->dropColumn(['groups_read_at', 'groups_without_a_vendor']));
    }
};
