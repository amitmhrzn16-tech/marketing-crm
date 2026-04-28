<?php

declare(strict_types=1);

namespace App\Enums;

enum TriggerEvent: string
{
    case LeadCreated         = 'lead.created';
    case LeadStatusChanged   = 'lead.status_changed';
    case LeadAssigned        = 'lead.assigned';
    case ParcelSynced        = 'lead.parcel_synced';
    case ClientCreated       = 'client.created';
    case ClientStatusChanged = 'client.status_changed';
    case ClientPriorityChanged = 'client.priority_changed';
    case ClientAssigned      = 'client.assigned';
    case ClientKycCompleted  = 'client.kyc_completed';
    case ContentPublished    = 'content.published';
    case TargetMissed        = 'target.missed';
}
