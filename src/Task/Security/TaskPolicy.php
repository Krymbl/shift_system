<?php

declare(strict_types=1);

namespace App\Task\Security;

use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\Task\Service\TaskStatusChangeService;

final readonly class TaskPolicy
{
    public function __construct(
        private TaskStatusChangeService $taskStatusChangeService,
    ) {
    }

    public function canDelete(Task $task): bool
    {
        return $task->getStatus() === TaskStatus::NEW && !$this->taskStatusChangeService->wasAssigned($task);
    }
}
