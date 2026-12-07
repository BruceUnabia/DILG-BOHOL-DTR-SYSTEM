<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case Endorsed = 'endorsed';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
