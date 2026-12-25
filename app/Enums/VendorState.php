<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a client is on its way to being a vendor. The last five are accounting's own words. */
enum VendorState: string
{
    case Incomplete = 'incomplete';
    case Waiting = 'waiting';
    case Back = 'back';
    case Approved = 'approved';
    case Trying = 'trying again';
    case Person = 'needs a person';
    case Practised = 'practised';
    case Done = 'done';

    /** Before an admin's yes: the details can be typed, and nothing has left marketing. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Incomplete, self::Waiting, self::Back], true);
    }

    /** Given to accounting, which hasn't said its last word. */
    public function isGoing(): bool
    {
        return in_array($this, [self::Approved, self::Trying], true);
    }
}
