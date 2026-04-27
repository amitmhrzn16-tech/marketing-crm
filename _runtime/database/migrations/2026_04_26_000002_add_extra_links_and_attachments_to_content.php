<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('content_schedules', function (Blueprint $table) {
            $table->json('extra_links')->nullable()->after('video_url');
        });

        Schema::create('content_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_schedule_id')->constrained('content_schedules')->cascadeOnDelete();
            $table->string('file_name');
            $table->string('mime_type', 191);
            $table->string('path');
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('content_schedule_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_attachments');
        Schema::table('content_schedules', function (Blueprint $table) {
            $table->dropColumn('extra_links');
        });
    }
};
