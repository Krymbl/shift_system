<?php

declare(strict_types=1);

namespace App\Catalog\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class ServiceTypeFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'name' => 'Название',
        'employeePay' => 'Оплата сотруднику',
        'clientPrice' => 'Цена клиенту',
        'durationMinutes' => 'Длительность',
        'createdAt' => 'Дата создания',
    ];

    public ?int $serviceTypeId = null;
    public ?bool $active = null;
}
