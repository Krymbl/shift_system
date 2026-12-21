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
use App\Task\Entity\TaskStatusChange;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeValidationException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use App\Task\Service\TaskTransitionService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ShiftClosingService
{
    public function __construct(
        private ShiftService $shiftService,
        private TaskTransitionService $taskTransitionService,
        private TaskService $taskService,
        private TaskStatusChangeService $taskStatusChangeService,
        private LedgerEntryService $ledgerEntryService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param list<Shift> $shifts
     * @return array<int, array{tasks: list<Task>, confirmation: string}>
     * @throws TaskTransitionNotAllowedException
     * todo озвращать предупреждение аяксом в модалке?
     */
    public function getClosingWarnings(array $shifts): array
    {
        $open = array_values(array_filter($shifts, static fn (Shift $shift): bool => $shift->isOpen()));

        $groups = $this->taskService->getUnfinishedGroupedByShift($open);
        $latest = $this->taskStatusChangeService->getLatestByTasks(array_merge(...array_values($groups)));

        return array_map(function (array $tasks) use ($latest): array {
            return [
                'tasks' => $tasks,
                'confirmation' => $this->taskConfirmation($tasks, $latest),
            ];
        }, $groups);
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryShiftAlreadyRecordedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskStatusChangeValidationException
     * @throws TaskTransitionNotAllowedException
     */
    public function close(int $id, User $actor, string $confirmation = ''): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor, $confirmation): void {
            $shift = $this->shiftService->getById($id, LockMode::PESSIMISTIC_WRITE);
            if (!$shift->isOpen()) {
                throw new ShiftStateException('Закрыть можно только открытую смену');
            }

            $tasks = $this->taskService->getUnfinishedByShift($shift, LockMode::PESSIMISTIC_WRITE);
            $latest = $this->taskStatusChangeService->getLatestByTasks($tasks);
            if ($confirmation !== $this->taskConfirmation($tasks, $latest)) {
                throw new ShiftStateException(
                    'Проверьте актуальный список незавершённых задач и подтвердите их возврат'
                );
            }

            $shift->close($actor, $tasks !== []);
            foreach ($tasks as $task) {
                $this->taskTransitionService->release($task, $shift, $actor);
            }
            $this->ledgerEntryService->accrueForShift($shift);
        });
    }

    /**
     * @param list<Task> $tasks
     * @param array<int, TaskStatusChange> $latest
     */
    private function taskConfirmation(array $tasks, array $latest): string
    {
        usort($tasks, static fn (Task $a, Task $b): int => $a->getId() <=> $b->getId());

        return implode(',', array_map(
            static fn (Task $task): string => implode(':', [
                $task->getId(),
                $task->getStatus()->value,
                ($latest[$task->getId()] ?? null)?->getId() ?? 0,
            ]),
            $tasks,
        ));
    }
}
