<?php

declare(strict_types=1);

namespace App\Dashboard\Service;

use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\Shift\Service\ShiftService;
use App\Task\Enum\TaskStatus;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;

final readonly class EmployeeDashboardService
{
    public function __construct(
        private ShiftService $shiftService,
        private EmployeeAssignmentService $assignmentService,
        private TaskService $taskService,
        private TaskStatusChangeService $taskStatusChangeService,
    ) {
    }

    public function getData(User $user): array
    {
        $shift = $this->shiftService->getActiveByUser($user);
        if ($shift === null) {
            return [
                'shift' => null,
                'previousStatus' => $this->shiftService->getLatestStatusByUser($user),
                'assignments' => $this->assignmentService->getActiveByUser($user),
            ];
        }

        if (!$shift->isOpen()) {
            return ['shift' => $shift];
        }

        $tasks = $this->taskService->getUnfinishedByShiftWithChecklist($shift);
        $latest = $this->taskStatusChangeService->getLatestByTasks($tasks);
        $accepted = $this->taskService->countAcceptedByShifts([$shift]);
        $counts = [
            TaskStatus::ASSIGNED->value => 0,
            TaskStatus::IN_PROGRESS->value => 0,
            TaskStatus::SUBMITTED->value => 0,
            TaskStatus::ACCEPTED->value => $accepted[$shift->getId()] ?? 0,
        ];
        $overdue = [];
        $now = new \DateTimeImmutable();
        $groups = [];
        foreach ($tasks as $task) {
            $status = $task->getStatus();
            ++$counts[$status->value];
            if ($status !== TaskStatus::SUBMITTED && $task->getDeadlineAt() !== null && $task->getDeadlineAt() < $now) {
                $overdue[] = $task;
            } else {
                $groups[$status->value][] = $task;
            }
        }

        $openedAt = $shift->getOpenedAt();

        return [
            'shift' => $shift,
            'durationMinutes' => $openedAt === null ? null : intdiv(max(0, time() - $openedAt->getTimestamp()), 60),
            'counts' => $counts,
            'tasks' => [
                ...$overdue,
                ...($groups[TaskStatus::IN_PROGRESS->value] ?? []),
                ...($groups[TaskStatus::ASSIGNED->value] ?? []),
            ],
            'submitted' => $groups[TaskStatus::SUBMITTED->value] ?? [],
            'latest' => $latest,
        ];
    }
}
