<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('media_vault', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();

            $table->string('file_name');
            $table->string('disk')->default('s3');
            $table->string('path');                    // storage key
            $table->string('mime_type');
            $table->enum('kind', ['video', 'photo', 'pdf', 'audio', 'other']);
            $table->unsignedBigInteger('size_bytes');

            $table->json('tags')->nullable();          // ['raw', 'bts', 'product']
            $table->string('title')->nullable();
            $table->text('description')->nullable();

            $table->string('thumbnail_path')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();

            $table->timestamps();

            $table->index(['uploaded_by', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_vault');
    }
};
