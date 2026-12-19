<?php

namespace App\Enums;

enum AccessCodeUseResult: string
{
    case Accepted = 'accepted';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case Revoked = 'revoked';
    case Used = 'used';
    case WorkplaceInactive = 'workplace_inactive';

    public function message(): string
    {
        return match ($this) {
            self::Accepted => 'Access code accepted.',
            self::Invalid => 'This QR code or access code is not valid.',
            self::Expired => 'This access code has expired. Request a new one.',
            self::Used => 'This code has already been used. Request a new one.',
            self::Revoked => 'This access code has been revoked.',
            self::WorkplaceInactive => 'This workplace is not accepting attendance.',
        };
    }
}
