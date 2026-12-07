<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case HumanResources = 'hr';
    case ProvincialDirector = 'pd';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::HumanResources => 'Human Resources Officer',
            self::ProvincialDirector => 'Provincial Director',
            self::Employee => 'Employee',
        };
    }
}
