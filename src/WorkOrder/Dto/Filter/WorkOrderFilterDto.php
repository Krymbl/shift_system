<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;
use App\WorkOrder\Enum\WorkOrderStatus;

final class WorkOrderFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'createdAt' => 'Дата создания',
        'closedAt' => 'Дата закрытия',
        'paidAt' => 'Дата оплаты',
        'status' => 'Статус',
    ];

    public ?int $locationId = null;
    public ?int $workObjectId = null;
    public ?int $clientId = null;
    public ?WorkOrderStatus $status = null;
}
