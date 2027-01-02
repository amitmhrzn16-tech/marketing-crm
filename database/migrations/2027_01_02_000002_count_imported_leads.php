<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Only counts leads 262 to 399, to see why the clean-up found none as described. It changes nothing and prints no shop. */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }
        try {
            $leads = DB::table('leads')->whereBetween('id', [262, 399])->get(['id', 'name', 'source', 'status', 'created_at', 'updated_at', 'assigned_to', 'scrape_keyword']);
            $nepal = fn ($t) => $t === null ? 'none' : \Illuminate\Support\Carbon::parse($t, 'UTC')->setTimezone('Asia/Kathmandu')->format('Y-m-d H:00');
            $say = fn (string $what, callable $of) => print("\n  count {$what}: ".$leads->countBy($of)->map(fn ($n, $k) => "{$k}={$n}")->implode(', '));
            print("\n  count all: {$leads->count()}, every lead: ".DB::table('leads')->count());
            $say('name', fn ($l) => $l->name === 'Unknown' ? 'Unknown' : (strtolower(trim((string) $l->name)) === 'unknown' ? 'nearly Unknown' : 'has a name'));
            $say('source', fn ($l) => $l->source ?? 'none');
            $say('status', fn ($l) => $l->status);
            $say('created, Nepal', fn ($l) => $nepal($l->created_at));
            $say('changed, Nepal', fn ($l) => $nepal($l->updated_at));
            $say('assigned', fn ($l) => $l->assigned_to === null ? 'no' : 'yes');
            $say('found by search or import', fn ($l) => $l->scrape_keyword === null ? 'no' : 'yes');
            $say('all four as described', fn ($l) => $l->name === 'Unknown' && $l->source === 'import' && $l->status === 'lost' && str_starts_with($nepal($l->created_at), '2027-01-01') ? 'yes' : 'no');
            foreach (['lead_comments', 'messages', 'lead_attachments'] as $t) {
                print("\n  count with {$t}: ".DB::table($t)->whereBetween('lead_id', [262, 399])->distinct()->count('lead_id'));
            }
            print("\n  count Unknown elsewhere: ".DB::table('leads')->where('name', 'Unknown')->whereNotBetween('id', [262, 399])->count()."\n");
        } catch (\Throwable $e) {
            report($e);
            print("\n  count failed: ".class_basename($e)."\n");
        }
    }

    public function down(): void {}
};
