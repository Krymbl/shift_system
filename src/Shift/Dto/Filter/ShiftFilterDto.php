<?php

declare(strict_types=1);

namespace App\Shift\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;
use App\Shift\Enum\ShiftStatus;
use Symfony\Component\Validator\Constraints as Assert;

final class ShiftFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'createdAt' => 'Дата создания',
        'openedAt' => 'Дата открытия',
        'closedAt' => 'Дата закрытия',
        'status' => 'Статус',
    ];

    public ?int $locationId = null;
    public ?int $employeeId = null;
    public ?ShiftStatus $status = null;
    public bool $free = false;

    #[Assert\IsTrue(message: 'Для поиска свободных сотрудников выберите открытые смены или все статусы')]
    public function isAvailabilityValid(): bool
    {
        return !$this->free || $this->status === null || $this->status === ShiftStatus::OPEN;
    }
}
