<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\VendorCare;
use App\Services\VendorCareReader;
use Illuminate\Console\Command;

/** Each vendor's parcels and COD from accounting, and the problems in its chats. Off until an admin switches them on. */
class ReadVendorCare extends Command
{
    protected $signature = 'crm:read-vendor-care';

    protected $description = "Read vendors' parcels, COD and the problems their WhatsApp chats mention";

    public function handle(VendorCareReader $reader): int
    {
        $care = VendorCare::row();
        if ($care->figures_on) {
            $reader->figures($care);
        }
        if ($care->chats_on) {
            $reader->chats($care);
        }

        return self::SUCCESS;
    }
}
