<?php

declare(strict_types=1);

namespace App\Identity\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;

final class UserFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'lastName' => 'Фамилия',
        'firstName' => 'Имя',
        'email' => 'Почта',
        'phone' => 'Телефон',
        'createdAt' => 'Дата создания',
        'deactivatedAt' => 'Дата деактивации',
    ];

    public ?int $userId = null;

    public ?bool $active = null;
}
