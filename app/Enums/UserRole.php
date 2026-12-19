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
    case Opd = 'opd';

    public function recordsAttendance(): bool
    {
        return in_array($this, [self::Employee, self::FieldOfficer, self::Opd], true);
    }

    public function endorserRole(): ?self
    {
        return match ($this) {
            self::FieldOfficer => self::ClusterHead,
            self::Employee => self::Admin,
            default => null,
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
            self::Opd => 'OPD',
        };
    }
}
