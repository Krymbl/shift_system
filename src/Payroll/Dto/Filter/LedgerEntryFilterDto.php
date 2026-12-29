<?php

declare(strict_types=1);

namespace App\Payroll\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;
use App\Payroll\Enum\LedgerEntryType;

final class LedgerEntryFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'createdAt' => 'Дата создания',
        'amount' => 'Сумма',
        'type' => 'Тип записи',
    ];

    public ?int $employeeId = null;
    public ?LedgerEntryType $type = null;
}
