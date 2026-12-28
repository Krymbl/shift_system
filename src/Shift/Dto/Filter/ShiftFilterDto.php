<?php

declare(strict_types=1);

namespace App\Shift\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;
use App\Shift\Enum\ShiftStatus;

final class ShiftFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'createdAt' => 'Дата создания',
        'openedAt' => 'Дата открытия',
        'closedAt' => 'Дата закрытия',
        'status' => 'Статус',
    ];

    public ?int $locationId = null;
    public ?int $employeeId = null;
    public ?ShiftStatus $status = null;
}
