<?php

declare(strict_types=1);

namespace App\Organization\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class LocationFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'name' => 'Название',
        'address' => 'Адрес',
        'createdAt' => 'Дата создания',
        'closedAt' => 'Дата закрытия',
    ];

    public ?int $locationId = null;
    public ?bool $active = null;
}
