<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ShopReader;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/** Shops' public numbers and comments: take in what finished, and start the morning's reading if an admin switched it on. */
class ReadShops extends Command implements Isolatable
{
    protected $signature = 'crm:read-shops';

    protected $description = "Read shops' public Instagram and TikTok numbers through Apify, inside the monthly limit";

    public function handle(ShopReader $shops): int
    {
        $shops->follow();
        $shops->startDue();

        return self::SUCCESS;
    }
}
