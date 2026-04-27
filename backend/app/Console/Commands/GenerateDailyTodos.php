<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\ContentSchedule;
use App\Models\CreatorTodo;
use App\Models\DailyTarget;
use App\Models\User;
use Illuminate\Console\Command;

class GenerateDailyTodos extends Command
{
    protected $signature   = 'crm:generate-todos {--date= : ISO date, defaults to tomorrow}';
    protected $description = 'Build the daily to-do list for every content creator from scheduled posts and admin-set targets.';

    public function handle(): int
    {
        $date = $this->option('date')
            ? \Illuminate\Support\Carbon::parse($this->option('date'))
            : now()->addDay()->startOfDay();

        $created = 0;

        $creators = User::where('role', UserRole::ContentCreator)->get();

        foreach ($creators as $creator) {
            // 1) One to-do per scheduled post
            $schedules = ContentSchedule::query()
                ->where('creator_id', $creator->id)
                ->whereDate('scheduled_date', $date)
                ->get();

            foreach ($schedules as $s) {
                $todo = CreatorTodo::firstOrCreate(
                    [
                        'creator_id'  => $creator->id,
                        'schedule_id' => $s->id,
                        'todo_date'   => $date->toDateString(),
                    ],
                    [
                        'title'       => "Publish: {$s->title}",
                        'description' => "Platform: {$s->platform}" . ($s->scheduled_time ? " at {$s->scheduled_time}" : ''),
                    ],
                );
                if ($todo->wasRecentlyCreated) $created++;
            }

            // 2) One generic "Hit your target" to-do per platform-target for the day
            $targets = DailyTarget::query()
                ->where('creator_id', $creator->id)
                ->whereDate('target_date', $date)
                ->get();

            foreach ($targets as $t) {
                $todo = CreatorTodo::firstOrCreate(
                    [
                        'creator_id'  => $creator->id,
                        'schedule_id' => null,
                        'todo_date'   => $date->toDateString(),
                        'title'       => "Reach {$t->target_reach} on {$t->platform}",
                    ],
                    [
                        'description' => "Target set by admin: {$t->target_posts} posts · {$t->target_conversions} conversions.",
                    ],
                );
                if ($todo->wasRecentlyCreated) $created++;
            }
        }

        $this->info("Generated {$created} new to-do items for {$date->toDateString()}.");
        return self::SUCCESS;
    }
}
