<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\VendorState;
use App\Models\Client;
use App\Services\NewVendors;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

class FollowNewVendors extends Command implements Isolatable
{
    protected $signature = 'crm:follow-new-vendors';

    protected $description = 'Ask accounting how far the approved vendors are, and hand in those it could not take before';

    public function handle(NewVendors $vendors): int
    {
        if (! $vendors->isOn()) {
            return self::SUCCESS;
        }
        Client::whereIn('vendor_state', [VendorState::Approved->value, VendorState::Trying->value])
            ->orderBy('updated_at')->limit(50)->get()
            ->each(fn (Client $client) => $vendors->follow($client));

        return self::SUCCESS;
    }
}
