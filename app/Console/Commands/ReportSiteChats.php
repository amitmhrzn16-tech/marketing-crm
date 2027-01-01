<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SiteChat;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/** Tells the team in Slack about talks on the website chat that went quiet. */
class ReportSiteChats extends Command implements Isolatable
{
    protected $signature = 'crm:report-site-chats';

    protected $description = 'Report finished talks on the website chat to Slack';

    public function handle(SiteChat $chat): int
    {
        $this->info($chat->reportQuiet().' talks reported.');

        return self::SUCCESS;
    }
}
