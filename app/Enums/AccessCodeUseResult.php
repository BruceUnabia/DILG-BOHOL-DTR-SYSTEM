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
            self::Invalid => 'Invalid code. Scan the workplace QR code or check your own one-time code.',
            self::Expired => 'This access code has expired. Request a new one.',
            self::Used => 'This code has already been used. Request a new one.',
            self::Revoked => 'This code was revoked. Scan the workplace QR code or request a new code.',
            self::WorkplaceInactive => 'This workplace is not accepting attendance.',
        };
    }
}
