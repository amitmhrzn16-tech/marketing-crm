<?php

declare(strict_types=1);

namespace App\Enums;

enum TriggerAction: string
{
    case SendWhatsApp = 'send_whatsapp';
    case SendEmail    = 'send_email';
    case SendSms      = 'send_sms';
    case AssignOwner  = 'assign_owner';
    case AddTag       = 'add_tag';
    case Webhook      = 'webhook';
}
