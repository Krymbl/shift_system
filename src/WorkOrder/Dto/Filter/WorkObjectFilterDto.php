<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class WorkObjectFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'identifier' => 'Идентификатор',
        'createdAt' => 'Дата создания',
    ];

    public ?int $clientId = null;
    public ?bool $active = null;
}
