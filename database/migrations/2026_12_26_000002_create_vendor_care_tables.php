<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row: what an admin switched on, and when each source was last read.
        Schema::create('vendor_care', function (Blueprint $table) {
            $table->id();
            $table->boolean('figures_on')->default(false);
            $table->boolean('chats_on')->default(false);
            $table->boolean('sales_see_cod')->default(false);
            $table->date('figures_from')->nullable();
            $table->date('figures_to')->nullable();
            $table->timestamp('figures_read_at')->nullable();
            $table->string('figures_problem', 500)->nullable();
            $table->timestamp('chats_read_at')->nullable();
            $table->string('chats_problem', 500)->nullable();
            $table->unsignedBigInteger('last_message_id')->default(0);
            $table->timestamps();
        });

        // A vendor's month as accounting reads it from the DMS. Also vendors that aren't clients here.
        Schema::create('vendor_figures', function (Blueprint $table) {
            $table->id();
            $table->string('name_key')->unique();
            $table->string('name');
            $table->string('phone', 10)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->unsignedInteger('parcels')->default(0);
            $table->unsignedInteger('cancelled')->default(0);
            $table->unsignedInteger('on_the_way')->default(0);
            // Null: nobody counts it. That is not the same as none.
            $table->unsignedInteger('late')->nullable();
            $table->decimal('cod_paid', 14, 2)->default(0);
            $table->decimal('cod_on_the_way', 14, 2)->default(0);
            $table->decimal('cod_delivered', 14, 2)->default(0);
            $table->decimal('charges_due', 14, 2)->default(0);
            $table->date('last_parcel_on')->nullable();
            $table->timestamps();
        });

        // What a vendor's message was about. The words stay in messages; here is only the kind.
        Schema::create('vendor_problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->timestamp('said_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['message_id', 'kind']);
            $table->index(['settled_at', 'said_at']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->timestamp('chat_read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('chat_read_at'));
        Schema::dropIfExists('vendor_problems');
        Schema::dropIfExists('vendor_figures');
        Schema::dropIfExists('vendor_care');
    }
};
