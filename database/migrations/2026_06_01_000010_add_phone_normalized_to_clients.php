<?php

declare(strict_types=1);

use App\Models\Client;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supports the bidirectional client <-> accounting-vendor sync:
 *
 *  - phone_normalized: canonical mobile (see PhoneNormalizer), the indexed
 *    match key both systems dedupe on. Kept in sync via a Client saving hook.
 *  - email becomes nullable: accounting vendors often have no email, and the
 *    inbound partner-client webhook must be able to create those. The unique
 *    index stays — multiple NULLs are allowed, so it still blocks dupes.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('phone_normalized', 10)->nullable()->after('mobile');
            $table->index('phone_normalized');
            $table->string('email', 160)->nullable()->change();
        });

        Client::query()->select(['id', 'mobile'])->chunkById(500, function ($clients) {
            foreach ($clients as $client) {
                $canonical = PhoneNormalizer::canonical($client->mobile);
                if ($canonical !== null) {
                    Client::whereKey($client->id)->update(['phone_normalized' => $canonical]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['phone_normalized']);
            $table->dropColumn('phone_normalized');
            // Note: email is left nullable on rollback to avoid failing on rows
            // that were created without one while this migration was applied.
        });
    }
};
