<?php

declare(strict_types=1);

namespace App\Organization\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class EmployeeAssignmentFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'startedAt' => 'Начало',
        'endedAt' => 'Окончание',
        'hourlyRate' => 'Часовая ставка',
        'createdAt' => 'Дата создания',
    ];

    public ?int $departmentId = null;
    public ?int $employeeId = null;
    public ?bool $active = null;
}
