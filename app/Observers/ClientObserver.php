<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\TriggerEvent;
use App\Models\Client;
use App\Services\AccountingVendorSync;
use App\Services\AutomationEngine;

final class ClientObserver
{
    public function __construct(
        private readonly AutomationEngine $engine,
        private readonly AccountingVendorSync $accountingSync,
    ) {
    }

    public function created(Client $client): void
    {
        $this->engine->fire(TriggerEvent::ClientCreated, [
            'status'   => $this->enumValue($client->status),
            'priority' => $this->enumValue($client->priority),
        ], $client);

        // Mirror the new client to the accounting vendor directory. Best-effort;
        // no-op until configured. Inbound upserts run under withoutEvents, so
        // this never fires for clients that came FROM accounting (loop guard).
        // A vendor on its way through NewVendors is made there, after an
        // admin's yes, and not by this older sync.
        if (! $client->isHeld()) {
            $this->accountingSync->push($client);
        }
    }

    public function updated(Client $client): void
    {
        if (! $client->isHeld()) {
            $this->accountingSync->push($client);
        }

        if ($client->wasChanged('assigned_user_id')) {
            $this->engine->fire(TriggerEvent::ClientAssigned, [
                'assigned_to' => $client->assigned_user_id,
            ], $client);
        }

        if ($client->wasChanged('status')) {
            $this->engine->fire(TriggerEvent::ClientStatusChanged, [
                'from_status' => $this->enumValue($client->getOriginal('status')),
                'to_status'   => $this->enumValue($client->status),
            ], $client);
        }

        if ($client->wasChanged('priority')) {
            $this->engine->fire(TriggerEvent::ClientPriorityChanged, [
                'from_priority' => $this->enumValue($client->getOriginal('priority')),
                'to_priority'   => $this->enumValue($client->priority),
            ], $client);
        }

        $kycChanged = $client->wasChanged('kyc_business_complete')
                   || $client->wasChanged('kyc_personal_complete');
        if ($kycChanged && $client->kyc_business_complete && $client->kyc_personal_complete) {
            $this->engine->fire(TriggerEvent::ClientKycCompleted, [], $client);
        }
    }

    private function enumValue(mixed $v): mixed
    {
        return is_object($v) ? ($v->value ?? (string) $v) : $v;
    }
}
