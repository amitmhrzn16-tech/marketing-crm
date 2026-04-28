<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('content_schedules', function (Blueprint $table) {
            $table->string('video_url', 500)->nullable()->after('post_url');
            $table->foreignId('verified_by')->nullable()->after('approved_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by');
        });
    }

    public function down(): void
    {
        Schema::table('content_schedules', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropColumn(['video_url', 'verified_by', 'verified_at']);
        });
    }
};
