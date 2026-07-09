<?php

declare(strict_types=1);

namespace App\Enums;

enum VisitOutcome: string
{
    case Interested   = 'interested';
    case FollowUp     = 'follow_up';
    case Closed       = 'closed';
    case NotAvailable = 'not_available';
    case Other        = 'other';
}
