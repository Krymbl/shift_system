<?php

declare(strict_types=1);

namespace App\Shift\Service;

use App\Identity\Entity\User;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException;
use App\Payroll\Service\LedgerEntryService;
use App\Shift\Entity\Shift;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Task\Entity\Task;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use App\Task\Service\TaskTransitionService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class ShiftClosingService
{
    public function __construct(
        private ShiftService $shiftService,
        private TaskTransitionService $taskTransitionService,
        private TaskService $taskService,
        private TaskStatusChangeService $taskStatusChangeService,
        private LedgerEntryService $ledgerEntryService,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @param list<Shift> $shifts
     * @return array<int, array{tasks: list<Task>, confirmation: string}>
     * @throws TaskTransitionNotAllowedException
     */
    public function getClosingWarnings(array $shifts): array
    {
        $open = array_values(array_filter($shifts, static fn (Shift $shift): bool => $shift->isOpen()));

        $groups = $this->taskService->getUnfinishedGroupedByShift($open);
        $latestIds = $this->taskStatusChangeService->getLatestIdsByTasks(array_merge(...array_values($groups)));

        return array_map(function (array $tasks) use ($latestIds): array {
            return [
                'tasks' => $tasks,
                'confirmation' => $this->taskConfirmation($tasks, $latestIds),
            ];
        }, $groups);
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryShiftAlreadyRecordedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskTransitionNotAllowedException
     */
    public function close(int $id, User $actor, string $confirmation = ''): void
    {
        $released = $this->entityManager->wrapInTransaction(function () use ($id, $actor, $confirmation): int {
            $shift = $this->shiftService->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->shiftService->ensureOpen($shift);

            $tasks = $this->taskService->getUnfinishedByShift($shift, LockMode::PESSIMISTIC_WRITE);
            $latestIds = $this->taskStatusChangeService->getLatestIdsByTasks($tasks);
            if ($confirmation !== $this->taskConfirmation($tasks, $latestIds)) {
                throw new ShiftStateException(
                    'Проверьте актуальный список незавершённых задач и подтвердите их возврат'
                );
            }

            $shift->close($actor, $tasks !== []);
            foreach ($tasks as $task) {
                $this->taskTransitionService->release($task, $shift, $actor);
            }
            $this->ledgerEntryService->accrueForShift($shift);

            return count($tasks);
        });

        if ($released > 0) {
            $this->auditLogger->warning('Смена закрыта принудительно', [
                'shiftId' => $id,
                'actorId' => $actor->getId(),
                'releasedTasks' => $released,
            ]);
        }
    }

    /**
     * @param list<Task> $tasks
     * @param array<int, int> $latestIds
     */
    private function taskConfirmation(array $tasks, array $latestIds): string
    {
        return implode(',', array_map(
            static fn (Task $task): string => implode(':', [
                $task->getId(),
                $task->getStatus()->value,
                $latestIds[$task->getId()] ?? 0,
            ]),
            $tasks,
        ));
    }
}
