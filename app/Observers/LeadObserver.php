<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\LeadStatus;
use App\Enums\TriggerEvent;
use App\Models\Lead;
use App\Services\AutomationEngine;

final class LeadObserver
{
    public function __construct(private readonly AutomationEngine $engine)
    {
    }

    public function created(Lead $lead): void
    {
        $this->engine->fire(TriggerEvent::LeadCreated, [
            'source' => $lead->source,
            'status' => is_object($lead->status) ? $lead->status->value : $lead->status,
        ], $lead);
    }

    public function updated(Lead $lead): void
    {
        // Assignment change
        if ($lead->wasChanged('assigned_to')) {
            $this->engine->fire(TriggerEvent::LeadAssigned, [
                'assigned_to' => $lead->assigned_to,
            ], $lead);
        }

        // Status change — the spec's canonical example:
        //   Event: Lead Status Changed  →  Condition: to: Converted  →  Action: Send WhatsApp.
        if ($lead->wasChanged('status')) {
            $from = $lead->getOriginal('status');
            $to   = $lead->status?->value;

            // Stamp converted_at exactly once.
            if ($lead->status === LeadStatus::Converted && !$lead->converted_at) {
                $lead->forceFill(['converted_at' => now()])->saveQuietly();
            }

            $this->engine->fire(TriggerEvent::LeadStatusChanged, [
                'from_status' => is_object($from) ? $from->value : $from,
                'to_status'   => $to,
                'source'      => $lead->source,
            ], $lead);
        }

        // Parcel sync side-effect
        if ($lead->wasChanged('parcel_last_synced_at')) {
            $this->engine->fire(TriggerEvent::ParcelSynced, [
                'total_parcels' => $lead->total_parcels,
            ], $lead);
        }
    }
}
