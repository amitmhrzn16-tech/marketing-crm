<?php

declare(strict_types=1);

namespace App\Enums;

enum ClientStatus: string
{
    case New        = 'New';
    case InProgress = 'In-Progress';
    case Added      = 'Added';

    public function label(): string
    {
        return $this->value;
    }
}
