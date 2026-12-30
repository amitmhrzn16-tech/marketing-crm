<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LeadFit;
use Illuminate\Console\Command;

/** Score leads that are new or changed. It messages nobody and calls no other service. */
class ScoreLeads extends Command
{
    protected $signature = 'crm:score-leads';

    protected $description = 'Score how well new and changed leads suit a courier';

    public function handle(LeadFit $fit): int
    {
        $this->info($fit->scoreDue().' leads scored.');

        return self::SUCCESS;
    }
}
