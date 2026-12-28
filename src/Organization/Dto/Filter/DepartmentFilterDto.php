<?php

declare(strict_types=1);

namespace App\Organization\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class DepartmentFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'name' => 'Название',
        'createdAt' => 'Дата создания',
        'closedAt' => 'Дата закрытия',
    ];

    public ?int $locationId = null;
    public ?int $departmentId = null;
    public ?bool $active = null;
}
