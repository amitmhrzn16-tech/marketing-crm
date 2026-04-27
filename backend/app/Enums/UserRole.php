<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Admin           = 'admin';
    case ContentCreator  = 'content_creator';
    case SalesMarketing  = 'sales_marketing';

    public function label(): string
    {
        return match ($this) {
            self::Admin          => 'Admin',
            self::ContentCreator => 'Content Creator',
            self::SalesMarketing => 'Sales / Marketing',
        };
    }
}
