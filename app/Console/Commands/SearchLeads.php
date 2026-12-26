<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LeadSearches;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/** Start the searches whose time has come, and take in what finished. Off until an admin switches it on. */
class SearchLeads extends Command implements Isolatable
{
    protected $signature = 'crm:search-leads';

    protected $description = 'Run the scheduled searches for shops through Apify, inside the monthly limit';

    public function handle(LeadSearches $searches): int
    {
        $searches->startDue();
        $searches->follow();

        return self::SUCCESS;
    }
}
