<?php

declare(strict_types=1);

namespace App\Enums;

enum ParcelSyncMode: string
{
    case Manual = 'manual';
    case Api    = 'api';
}
