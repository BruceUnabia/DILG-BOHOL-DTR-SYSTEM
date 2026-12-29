<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case Endorsed = 'endorsed';
    case Returned = 'returned';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function reviewStage(UserRole $applicant, bool $officialBusiness = false): ?string
    {
        if (in_array($this, [self::Approved, self::Rejected], true)) {
            return null;
        }

        if ($this === self::Endorsed && ($officialBusiness || $applicant !== UserRole::FieldOfficer)) {
            return 'With HR for final approval';
        }

        $reviewer = match ($applicant) {
            UserRole::FieldOfficer => 'Cluster Head',
            UserRole::ProgramCoordinator => 'HR',
            default => 'office administrator',
        };

        return ($this === self::Returned ? 'Returned to ' : 'With ').$reviewer;
    }

    public function reviewConflict(): string
    {
        return match ($this) {
            self::Approved => 'This request has already been approved.',
            self::Rejected => 'This request has already been rejected.',
            self::Endorsed => 'This request has already been sent to HR.',
            self::Returned => 'This request has already been returned for review.',
            self::Pending => 'This request is assigned to another reviewer.',
        };
    }
}
