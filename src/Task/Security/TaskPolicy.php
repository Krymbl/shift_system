<?php

declare(strict_types=1);

namespace App\Task\Security;

use App\Identity\Entity\User;
use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use App\Task\Enum\TaskStatus;
use App\Task\Service\TaskStatusChangeService;
use App\WorkOrder\Enum\WorkOrderStatus;
use Twig\Attribute\AsTwigTest;

final readonly class TaskPolicy
{
    public function __construct(
        private TaskStatusChangeService $taskStatusChangeService,
    ) {
    }

    public function isPerformer(Task|TaskStatusChange $task, User $actor): bool
    {
        return $actor->getId() !== null
            && $task->getShift()?->getEmployee()->getUser()->getId() === $actor->getId();
    }

    #[AsTwigTest('self_acceptance')]
    public function isSelfAcceptance(TaskStatusChange $change): bool
    {
        return $change->getToStatus() === TaskStatus::ACCEPTED
            && $change->getChangedBy() !== null
            && $this->isPerformer($change, $change->getChangedBy());
    }

    public function canDelete(Task $task, ?bool $wasAssigned = null): bool
    {
        return $task->getStatus() === TaskStatus::NEW
            && !($wasAssigned ?? $this->taskStatusChangeService->wasAssigned($task));
    }

    /** @param list<Task> $tasks */
    public function getRemovalActions(array $tasks): array
    {
        $states = $this->taskStatusChangeService->getRemovalStates($tasks);
        $actions = [];
        foreach ($tasks as $task) {
            $state = $states[$task->getId()] ?? null;
            if (!$state || in_array($task->getStatus(), [TaskStatus::ACCEPTED, TaskStatus::CANCELLED], true)) {
                continue;
            }

            $actions[$task->getId()] = [
                'delete' => $this->canDelete($task, (bool) $state['assigned']),
                'lastChangeId' => $state['lastChangeId'],
            ];
        }

        return $actions;
    }

    public function canReopen(Task $task): bool
    {
        $order = $task->getWorkOrder();

        return $task->getStatus() === TaskStatus::CANCELLED
            && !$task->getLocation()->isClosed()
            && ($order === null || $order->getStatus() === WorkOrderStatus::OPEN);
    }
}
