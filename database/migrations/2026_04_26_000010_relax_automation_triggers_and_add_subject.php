<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Drop the SQLite CHECK constraint on automation_triggers.event/action
     * (so new enum values can be inserted) and add polymorphic subject
     * columns to automation_trigger_logs (so client-targeted automations
     * can be logged alongside lead-targeted ones).
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // SQLite-specific rebuild — ALTER TABLE can't drop CHECK constraints.
            DB::statement('PRAGMA foreign_keys = OFF;');

            DB::statement('
                CREATE TABLE automation_triggers__new (
                    id integer primary key autoincrement not null,
                    created_by integer not null,
                    name varchar not null,
                    is_active tinyint(1) not null default 1,
                    event varchar not null,
                    "condition" text,
                    action varchar not null,
                    action_payload text not null,
                    delay_minutes integer not null default 0,
                    fired_count integer not null default 0,
                    last_fired_at datetime,
                    created_at datetime,
                    updated_at datetime,
                    foreign key (created_by) references users(id) on delete cascade
                )
            ');

            DB::statement('
                INSERT INTO automation_triggers__new
                  (id, created_by, name, is_active, event, "condition", action, action_payload,
                   delay_minutes, fired_count, last_fired_at, created_at, updated_at)
                SELECT
                   id, created_by, name, is_active, event, "condition", action, action_payload,
                   delay_minutes, fired_count, last_fired_at, created_at, updated_at
                FROM automation_triggers
            ');

            DB::statement('DROP TABLE automation_triggers');
            DB::statement('ALTER TABLE automation_triggers__new RENAME TO automation_triggers');
            DB::statement('CREATE INDEX automation_triggers_event_is_active_index ON automation_triggers (event, is_active)');
            DB::statement('PRAGMA foreign_keys = ON;');
        }

        Schema::table('automation_trigger_logs', function (Blueprint $table) {
            $table->string('subject_type', 32)->nullable()->after('lead_id');
            $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            $table->index(['subject_type', 'subject_id']);
        });

    }

    public function down(): void
    {
        // One-way migration — re-adding the CHECK constraint would reject
        // already-valid client.* rows.
    }
};
