<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SupportNews;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

class SendSupportNews extends Command implements Isolatable
{
    protected $signature = 'crm:send-support-news';

    protected $description = 'Send the support system the news it has not taken yet';

    public function handle(SupportNews $news): int
    {
        $this->info($news->sendDue().' sent or tried.');

        return self::SUCCESS;
    }
}
