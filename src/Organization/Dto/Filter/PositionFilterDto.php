<?php

declare(strict_types=1);

namespace App\Organization\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class PositionFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'name' => 'Название',
        'createdAt' => 'Дата создания',
        'archivedAt' => 'Дата архивации',
    ];

    public ?int $positionId = null;
    public ?bool $active = null;
}
