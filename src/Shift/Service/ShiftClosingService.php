<?php

declare(strict_types=1);

namespace App\Shift\Service;

use App\Identity\Entity\User;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException;
use App\Payroll\Service\LedgerEntryService;
use App\Shift\Entity\Shift;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Task\Entity\Task;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Service\TaskService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ShiftClosingService
{
    public function __construct(
        private ShiftService $shifts,
        private TaskService $tasks,
        private LedgerEntryService $ledger,
        private EntityManagerInterface $entityManager,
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

        return array_map(function ($tasks) {
            return [
                'tasks' => $tasks,
                'confirmation' => $this->taskConfirmation($tasks),
            ];
        }, $this->tasks->getUnfinishedGroupedByShift($open));
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryShiftAlreadyRecordedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskTransitionNotAllowedException
     */
    public function close(int $id, User $actor, string $confirmation = ''): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor, $confirmation): void {
            $shift = $this->shifts->getById($id, LockMode::PESSIMISTIC_WRITE);
            if (!$shift->isOpen()) {
                throw new ShiftStateException('Закрыть можно только открытую смену');
            }

            $tasks = $this->tasks->getUnfinishedByShift($shift, LockMode::PESSIMISTIC_WRITE);
            if ($tasks !== [] && $confirmation !== $this->taskConfirmation($tasks)) {
                throw new ShiftStateException(
                    'Проверьте актуальный список незавершённых задач и подтвердите их возврат'
                );
            }

            $shift->close($actor, $tasks !== []);
            foreach ($tasks as $task) {
                $this->tasks->release($task, $shift, $actor);
            }
            $this->ledger->accrueForShift($shift);
        });
    }

    /** @param list<Task> $tasks */
    private function taskConfirmation(array $tasks): string
    {
        return implode(',', array_map(
            static fn (Task $task): string => $task->getId() . ':' . $task->getStatus()->value,
            $tasks,
        ));
    }
}
