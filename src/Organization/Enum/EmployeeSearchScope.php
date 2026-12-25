<?php

declare(strict_types=1);

namespace App\Organization\Enum;

enum EmployeeSearchScope: string
{
    case ACTIVE = 'active';
    case ALL = 'all';
    case PAYROLL = 'payroll';
    case ASSIGNMENTS = 'assignments';
    case SHIFTS = 'shifts';
}
