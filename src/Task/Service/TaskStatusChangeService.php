<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Identity\Entity\User;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use App\Task\Enum\TaskStatus;
use App\Task\Repository\TaskStatusChangeRepository;

final readonly class TaskStatusChangeService
{
    public function __construct(
        private TaskStatusChangeRepository $repository,
    ) {
    }

    /** @param list<Task> $tasks */
    public function getRemovalStates(array $tasks): array
    {
        return $this->repository->findRemovalStates($tasks);
    }

    /** @param list<TaskStatusChange>|null $changes */
    public function wasAssigned(Task $task, ?array $changes = null): bool
    {
        return $changes === null
            ? $this->repository->wasAssigned($task)
            : array_any(
                $changes,
                static fn (TaskStatusChange $change): bool => $change->getToStatus() === TaskStatus::ASSIGNED,
            );
    }

    /** @return list<TaskStatusChange> */
    public function getAllByTaskId(int $taskId): array
    {
        return $this->repository->findAllByTaskId($taskId);
    }

    /**
     * @param list<Task> $tasks
     * @return array<int, int>
     */
    public function getLatestIdsByTasks(array $tasks): array
    {
        return $this->repository->findLatestIdsByTasks($tasks);
    }

    /** @return array<int, TaskStatusChange> */
    public function getLatestByTasks(array $tasks): array
    {
        return $this->repository->findLatestByTasks($tasks);
    }

    public function getLatestId(Task $task): ?int
    {
        return $this->repository->findLatestIdByTask($task);
    }

    public function save(
        Task $task,
        ?TaskStatus $fromStatus,
        ?Shift $shift,
        ?User $changedBy,
        ?string $comment = null,
    ): void {
        if ($fromStatus === $task->getStatus()) {
            throw new \LogicException('Новый статус должен отличаться от предыдущего');
        }

        $change = new TaskStatusChange(
            task: $task,
            toStatus: $task->getStatus(),
            fromStatus: $fromStatus,
            changedBy: $changedBy,
            comment: $comment,
            shift: $shift,
        );
        $this->repository->save($change, false);
    }
}
