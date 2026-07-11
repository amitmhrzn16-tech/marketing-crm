<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admin-configurable dataset of visit outcomes (Settings → Visit
        // outcomes). Replaces the hardcoded VisitOutcome enum; client_visits
        // .outcome stores the `value` slug.
        Schema::create('visit_outcomes', function (Blueprint $table) {
            $table->id();
            $table->string('value', 40)->unique();
            $table->string('label', 80);
            $table->string('color', 20)->default('slate');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('visit_outcomes')->insert([
            ['value' => 'interested',    'label' => 'Interested',         'color' => 'emerald', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['value' => 'follow_up',     'label' => 'Follow-up needed',   'color' => 'sky',     'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['value' => 'closed',        'label' => 'Closed / converted', 'color' => 'violet',  'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['value' => 'not_available', 'label' => 'Not available',      'color' => 'slate',   'sort_order' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['value' => 'other',         'label' => 'Other',              'color' => 'slate',   'sort_order' => 5, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_outcomes');
    }
};
