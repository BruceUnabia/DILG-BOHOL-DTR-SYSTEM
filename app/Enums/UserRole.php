<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case HumanResources = 'hr';
    case ProvincialDirector = 'pd';
    case Employee = 'employee';
    case FieldOfficer = 'field_officer';
    case ClusterHead = 'cluster_head';
    case ProgramCoordinator = 'pc';

    public function recordsAttendance(): bool
    {
        return in_array($this, [self::Employee, self::FieldOfficer, self::ProgramCoordinator], true);
    }

    public function requiresMissingTimeOutCorrection(): bool
    {
        return in_array($this, [self::FieldOfficer, self::ProgramCoordinator], true);
    }

    /** @return list<RequestStatus> */
    public function reviewableStatusesFor(self $reviewer): array
    {
        return match ([$this, $reviewer]) {
            [self::FieldOfficer, self::ClusterHead] => [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned],
            [self::ProgramCoordinator, self::HumanResources] => [RequestStatus::Pending],
            [self::Employee, self::Admin] => [RequestStatus::Pending, RequestStatus::Returned],
            [self::Employee, self::HumanResources] => [RequestStatus::Endorsed],
            default => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::HumanResources => 'Human Resources Officer',
            self::ProvincialDirector => 'Provincial Director',
            self::Employee => 'Employee',
            self::FieldOfficer => 'Field Officer',
            self::ClusterHead => 'Cluster Head',
            self::ProgramCoordinator => 'PC (Program Coordinator)',
        };
    }
}
