<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LeadSites;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/** Read the shops' own websites that somebody asked to read. */
class ReadShopSites extends Command implements Isolatable
{
    protected $signature = 'crm:read-shop-sites';

    protected $description = "Read shops' own websites for what was asked: phone, COD, delivery and so on";

    public function handle(LeadSites $sites): int
    {
        $this->info($sites->readDue().' sites read.');

        return self::SUCCESS;
    }
}
