<?php

declare(strict_types=1);

namespace App\Organization\Dto\Fliter;

use App\Common\Dto\AbstractFilterDto;

final class EmployeeAssignmentFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'startedAt' => 'Начало',
        'endedAt' => 'Окончание',
        'hourlyRate' => 'Часовая ставка',
        'createdAt' => 'Дата создания',
    ];

    public ?int $employeeId = null;
    public ?bool $active = null;
}
