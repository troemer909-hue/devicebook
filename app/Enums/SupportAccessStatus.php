<?php

namespace App\Enums;

enum SupportAccessStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Denied = 'denied';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
