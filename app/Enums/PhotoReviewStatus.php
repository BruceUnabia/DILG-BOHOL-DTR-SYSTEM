<?php

namespace App\Enums;

enum PhotoReviewStatus: string
{
    case PendingReview = 'pending_review';
    case Verified = 'verified';
    case Flagged = 'flagged';

    public function label(): string
    {
        return match ($this) {
            self::PendingReview => 'Pending Review',
            self::Verified => 'Verified',
            self::Flagged => 'Flagged',
        };
    }
}
