<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('slack_configs', function (Blueprint $table) {
            $table->string('channel')->primary();   // 'content' | 'marketing'
            $table->boolean('enabled')->default(true);
            $table->string('webhook_url', 500)->nullable();
            $table->json('events')->nullable();
            $table->timestamps();
        });

        // Seed the two channels with the webhooks the admin provided so the
        // feature works out of the box. Admin can edit/disable in Settings.
        DB::table('slack_configs')->insert([
            [
                'channel'     => 'content',
                'enabled'     => true,
                'webhook_url' => 'https://hooks.slack.com/services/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',
                'events'      => json_encode([
                    'content.created',
                    'content.updated',
                    'content.comment_added',
                    'content.approved',
                    'content.rejected',
                    'content.verified',
                    'content.published',
                ]),
                'created_at'  => now(),
                'updated_at'  => now(),
            ],
            [
                'channel'     => 'marketing',
                'enabled'     => true,
                'webhook_url' => 'https://hooks.slack.com/services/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',
                'events'      => json_encode([
                    'lead.created',
                    'lead.webhook_received',
                    'client.created',
                ]),
                'created_at'  => now(),
                'updated_at'  => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('slack_configs');
    }
};
