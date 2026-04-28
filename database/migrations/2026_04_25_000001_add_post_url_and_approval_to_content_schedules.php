<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('content_schedules', function (Blueprint $table) {
            $table->string('post_url', 500)->nullable()->after('caption');
            $table->text('notes')->nullable()->after('post_url');

            $table->enum('approval_status', ['pending', 'approved', 'rejected'])
                ->default('pending')->after('status');
            $table->foreignId('approved_by')->nullable()->after('approval_status')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('rejection_reason', 500)->nullable()->after('approved_at');

            $table->index(['approval_status', 'scheduled_date']);
        });
    }

    public function down(): void
    {
        Schema::table('content_schedules', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropIndex(['approval_status', 'scheduled_date']);
            $table->dropColumn(['post_url', 'notes', 'approval_status', 'approved_by', 'approved_at', 'rejection_reason']);
        });
    }
};
