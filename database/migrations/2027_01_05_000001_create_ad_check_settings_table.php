<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_check_settings', function (Blueprint $table) {
            $table->id();
            // The most to pay for one result: {"NPR": {"chats": 150}}
            $table->json('most')->nullable();
            // The ads of the last exported file: names and sums. The file itself isn't kept.
            $table->longText('file')->nullable();
            $table->timestamp('file_at')->nullable();
            $table->foreignId('file_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_check_settings');
    }
};
