<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\BirthdayService;
use Illuminate\Console\Command;

class SendBirthdayGreetings extends Command
{
    protected $signature = 'crm:send-birthday-greetings
                            {--force : Send even to clients already greeted for this year\'s birthday}
                            {--dry-run : List today\'s birthdays without sending}';

    protected $description = "Send today's promotional birthday SMS (aakashsms) to clients whose birthday is today.";

    public function handle(BirthdayService $birthdays): int
    {
        $rows = $birthdays->today();

        if ($rows->isEmpty()) {
            $this->info('No client birthdays today.');
            return self::SUCCESS;
        }

        $this->info("{$rows->count()} birthday(s) today:");
        foreach ($rows as $row) {
            $this->line("  · {$row['name']} ({$row['mobile']})"
                . ($row['already_greeted'] ? ' — already greeted' : ''));
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        // Auto-send is opt-in: the dashboard button is the default path, so a
        // scheduled run stays silent unless BIRTHDAY_AUTO_SEND is enabled.
        if (!config('services.birthday.auto_send') && !$this->option('force')) {
            $this->warn('BIRTHDAY_AUTO_SEND is off — nothing sent. Use --force to send anyway.');
            return self::SUCCESS;
        }

        if (!$birthdays->providerReady()) {
            $this->error('No SMS provider configured. Set AAKASHSMS_AUTH_TOKEN (or BREVO_API_KEY).');
            return self::FAILURE;
        }

        $clients = Client::whereIn('id', $rows->pluck('id'))->get();
        $result  = $birthdays->sendMany($clients, null, null, (bool) $this->option('force'));

        $this->info("Sent {$result['sent']}, failed {$result['failed']}, skipped {$result['skipped']}.");
        foreach ($result['errors'] as $error) {
            $this->warn('  ' . $error);
        }

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
