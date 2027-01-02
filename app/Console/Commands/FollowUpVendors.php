<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\FollowUpSetting;
use App\Services\FollowUps;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/** Vendors that stopped or send less. Off until an admin picks Practice, and Live is a pick of its own. */
class FollowUpVendors extends Command implements Isolatable
{
    protected $signature = 'crm:follow-up-vendors';

    protected $description = 'Follow up vendors that stopped or send less, through accounting (off until switched on)';

    public function handle(FollowUps $followUps): int
    {
        $s = FollowUpSetting::row();
        $n = $followUps->run($s);
        $this->info("{$s->mode}: {$n}");

        return self::SUCCESS;
    }
}
