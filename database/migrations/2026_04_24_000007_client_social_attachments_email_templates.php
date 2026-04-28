<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('website', 255)->nullable()->after('address');
            $table->string('facebook_url', 255)->nullable()->after('website');
            $table->string('instagram_url', 255)->nullable()->after('facebook_url');
            $table->string('linkedin_url', 255)->nullable()->after('instagram_url');
            $table->string('twitter_url', 255)->nullable()->after('linkedin_url');
            $table->text('remarks')->nullable()->after('twitter_url');
        });

        Schema::create('client_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 255);
            $table->string('path', 512);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('subject', 200);
            $table->longText('body_html');
            $table->json('variables')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('name', 'email_templates_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('client_attachments');
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['website', 'facebook_url', 'instagram_url', 'linkedin_url', 'twitter_url', 'remarks']);
        });
    }
};
