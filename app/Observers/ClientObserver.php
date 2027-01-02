<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\TriggerEvent;
use App\Enums\VendorState;
use App\Models\Client;
use App\Models\VendorDetail;
use App\Services\AccountingVendorSync;
use App\Services\AutomationEngine;
use App\Services\SupportNews;
use App\Services\VendorKyc;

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

        if ($client->isHeld()) {
            $client->details()->create(['kyc_due_on' => VendorDetail::today()->addDays(VendorDetail::KYC_DAYS)->toDateString()]);
        }

        // Mirror the new client to the accounting vendor directory. Best-effort;
        // no-op until configured. Inbound upserts run under withoutEvents, so
        // this never fires for clients that came FROM accounting (loop guard).
        // A vendor on its way through NewVendors is made there, after an
        // admin's yes, and not by this older sync.
        if (! $client->isHeld()) {
            $this->accountingSync->push($client);
        }
        $this->tell($client);
    }

    /** The support team hears of a vendor at three points on its way. */
    private function tell(Client $client): void
    {
        [$event, $title, $body] = match ($client->vendor_state) {
            VendorState::Waiting => ['vendor.waiting', "New vendor waits for approval: {$client->name}", null],
            VendorState::Done => ['vendor.made', "{$client->name} can send parcels", null],
            VendorState::Person => ['vendor.stopped', "New vendor stopped on the way: {$client->name}", $client->vendor_note],
            default => [null, null, null],
        };
        if ($event !== null) {
            app(SupportNews::class)->happened($event, $title, $body, ['type' => 'vendor', 'id' => $client->id, 'name' => $client->name, 'phone' => $client->mobile], "/admin/vendors?open={$client->id}", "{$event}:{$client->id}");
        }
    }

    /** The row goes by itself; the picture of its document doesn't. */
    public function deleting(Client $client): void
    {
        app(VendorKyc::class)->drop($client->details?->kyc_file);
    }

    public function updated(Client $client): void
    {
        if ($client->wasChanged('vendor_state')) {
            $this->tell($client);
        }
        // One that was listed from the DMS is in accounting already, perhaps without its number.
        if (! $client->isHeld() && $client->added_from !== 'dms') {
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
