<?php

declare(strict_types=1);

namespace App\Task\Dto;

use App\Identity\Entity\User;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use Symfony\Component\Validator\Constraints as Assert;

final class TaskStatusChangeSaveDto
{
    #[Assert\NotNull(message: 'Укажите задачу')]
    public ?Task $task = null;

    public ?TaskStatus $fromStatus = null;

    #[Assert\NotNull(message: 'Укажите новый статус задачи')]
    #[Assert\NotEqualTo(propertyPath: 'fromStatus', message: 'Новый статус должен отличаться от предыдущего')]
    public ?TaskStatus $toStatus = null;

    public ?Shift $shift = null;

    public ?User $changedBy = null;

    #[Assert\When(
        expression: 'this.fromStatus?.value == "submitted" and this.toStatus?.value == "in_progress"',
        constraints: [
            new Assert\NotBlank(message: 'Укажите причину возврата на доработку', normalizer: 'trim'),
        ],
    )]
    public ?string $comment = null;
}
