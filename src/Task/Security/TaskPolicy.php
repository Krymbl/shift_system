<?php

declare(strict_types=1);

namespace App\Task\Security;

use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use App\Task\Enum\TaskStatus;
use App\Task\Service\TaskStatusChangeService;

final readonly class TaskPolicy
{
    public function __construct(
        private TaskStatusChangeService $taskStatusChangeService,
    ) {
    }

    /** @param list<TaskStatusChange>|null $changes */
    public function canDelete(Task $task, ?array $changes = null): bool
    {
        if ($task->getStatus() !== TaskStatus::NEW) {
            return false;
        }

        if ($changes === null) {
            return !$this->taskStatusChangeService->wasAssigned($task);
        }

        return !array_any(
            $changes,
            static fn (TaskStatusChange $change): bool => $change->getToStatus() === TaskStatus::ASSIGNED,
        );
    }
}
