<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BirthdayService;
use Illuminate\Console\Command;

class ListBirthdays extends Command
{
    protected $signature = 'crm:birthdays
                            {--days= : Days ahead to list, defaults to BIRTHDAY_WINDOW_DAYS}
                            {--json : Print the raw rows as JSON instead of a table}';

    protected $description = 'List client birthdays from today up to the given number of days ahead.';

    public function handle(BirthdayService $birthdays): int
    {
        $days = $this->option('days') !== null
            ? max(0, (int) $this->option('days'))
            : $birthdays->windowDays();

        $rows = $birthdays->upcoming($days);

        if ($this->option('json')) {
            $this->line((string) json_encode($rows->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        if ($rows->isEmpty()) {
            $this->info("No client birthdays in the next {$days} day(s).");
            return self::SUCCESS;
        }

        $this->table(
            ['Client', 'Birthday', 'When', 'Turning', 'Mobile', 'Assigned to', 'Greeted'],
            $rows->map(fn (array $r) => [
                $r['name'],
                $r['date'],
                $r['is_today'] ? 'today' : "in {$r['days_until']} day" . ($r['days_until'] === 1 ? '' : 's'),
                $r['turning'] ?? '—',
                $r['mobile'] ?: '—',
                $r['assigned_user']['name'] ?? '—',
                $r['already_greeted'] ? 'yes' : '—',
            ])->all(),
        );

        $today = $rows->where('is_today', true)->count();
        $this->info("{$rows->count()} birthday(s) in the next {$days} day(s) · {$today} today.");

        return self::SUCCESS;
    }
}
