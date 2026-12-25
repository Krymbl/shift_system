<?php

declare(strict_types=1);

namespace App\Customer\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class ClientFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'lastName' => 'Фамилия',
        'firstName' => 'Имя',
        'createdAt' => 'Дата создания',
    ];

    public ?int $clientId = null;
    public ?bool $active = null;
}
