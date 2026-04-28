<?php

declare(strict_types=1);

namespace App\Enums;

enum ContentStatus: string
{
    case Planned    = 'planned';
    case InProgress = 'in_progress';
    case Scheduled  = 'scheduled';
    case Published  = 'published';
    case Failed     = 'failed';
}
