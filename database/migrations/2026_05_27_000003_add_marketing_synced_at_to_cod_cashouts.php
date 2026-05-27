<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds marketing_synced_at to cod_cashouts.
   *
   * NULL  → not yet delivered to the marketing CRM.
   * value → timestamp of the last successful 2xx delivery.
   *
   * The outbound sync command (crm:sync-cod-cashouts-marketing) sets this
   * only on a 2xx response and leaves it NULL on any error so the row is
   * retried on the next scheduled run.
   *
   * Re-sync trigger: the command re-sends a row whenever its status or
   * amounts change after the last sync (handled via a WHERE condition that
   * compares source_updated_at > marketing_synced_at or IS NULL).
   */
return new class extends Migration
  {
        public function up(): void
    {
              Schema::table('cod_cashouts', function (Blueprint $table) {
                            // Nullable — NULL means "never successfully synced to marketing".
                                        $table->timestamp('marketing_synced_at')->nullable()->after('source_updated_at');

                                        // Index speeds up the WHERE marketing_synced_at IS NULL OR
                                        // source_updated_at > marketing_synced_at query run each scheduled cycle.
                                        $table->index('marketing_synced_at');
              });
    }

      public function down(): void
    {
              Schema::table('cod_cashouts', function (Blueprint $table) {
                            $table->dropIndex(['marketing_synced_at']);
                            $table->dropColumn('marketing_synced_at');
              });
    }
  };
