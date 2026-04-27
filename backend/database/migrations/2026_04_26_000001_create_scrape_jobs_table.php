<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('scrape_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('source', 32);
            $t->string('keyword', 160);
            $t->string('status', 16)->default('queued');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('records_fetched')->default(0);
            $t->unsignedInteger('created_leads')->default(0);
            $t->unsignedInteger('duplicate_leads')->default(0);
            $t->unsignedInteger('skipped_leads')->default(0);
            $t->text('error')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['status', 'created_at']);
            $t->index('requested_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrape_jobs');
    }
};
