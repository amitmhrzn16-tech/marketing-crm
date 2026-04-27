<?php

declare(strict_types=1);

namespace App\Enums;

enum LeadStatus: string
{
    case New        = 'new';
    case Contacted  = 'contacted';
    case Qualified  = 'qualified';
    case Converted  = 'converted';
    case Lost       = 'lost';
    case Dormant    = 'dormant';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Converted, self::Lost], true);
    }
}
