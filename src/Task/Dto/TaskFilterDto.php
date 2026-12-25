<?php

declare(strict_types=1);

namespace App\Task\Dto;

use App\Common\Dto\AbstractFilterDto;
use App\Task\Enum\TaskStatus;

final class TaskFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'name' => 'Название',
        'status' => 'Статус',
        'deadlineAt' => 'Срок',
        'createdAt' => 'Дата создания',
    ];

    public ?int $taskId = null;
    public ?TaskStatus $status = null;
}
