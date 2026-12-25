<?php

declare(strict_types=1);

namespace App\Organization\Dto\Fliter;

use App\Common\Dto\AbstractFilterDto;

final class EmployeeFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'lastName' => 'Фамилия',
        'firstName' => 'Имя',
        'hiredAt' => 'Дата найма',
        'firedAt' => 'Дата увольнения',
        'balance' => 'Баланс',
    ];

    public ?int $employeeId = null;
    public ?bool $active = null;
}
