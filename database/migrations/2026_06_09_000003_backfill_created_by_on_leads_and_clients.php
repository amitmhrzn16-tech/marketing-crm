<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-shot backfill for rows that pre-date the created_by column (#21).
 *
 * Strategy per row, in order of preference:
 *   1. The assignee FK (assigned_to / assigned_user_id) when present —
 *      best available signal for who owns the row historically.
 *   2. The lowest-id active admin user as a fallback.
 *   3. The lowest-id user of any kind if no admin exists.
 *
 * Rows that already have created_by set are not touched. The migration is
 * idempotent.
 */
return new class extends Migration {
    public function up(): void
    {
        $fallbackId = DB::table('users')
            ->where('is_active', true)
            ->where('role', 'admin')
            ->orderBy('id')
            ->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        if (!$fallbackId) {
            // No users yet — nothing to backfill against; safe no-op.
            return;
        }

        // Leads: prefer assigned_to, fall back to admin.
        DB::table('leads')
            ->whereNull('created_by')
            ->whereNotNull('assigned_to')
            ->update(['created_by' => DB::raw('assigned_to')]);

        DB::table('leads')
            ->whereNull('created_by')
            ->update(['created_by' => $fallbackId]);

        // Clients: prefer assigned_user_id, fall back to admin.
        DB::table('clients')
            ->whereNull('created_by')
            ->whereNotNull('assigned_user_id')
            ->update(['created_by' => DB::raw('assigned_user_id')]);

        DB::table('clients')
            ->whereNull('created_by')
            ->update(['created_by' => $fallbackId]);
    }

    public function down(): void
    {
        // No rollback — we can't tell backfilled rows from genuinely-stamped
        // ones after the fact. Reverting would risk dropping real creator data.
    }
};
