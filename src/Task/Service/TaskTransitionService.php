<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Identity\Entity\User;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Security\EmployeeOwnershipPolicy;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryTaskAlreadyRecordedException;
use App\Payroll\Service\LedgerEntryService;
use App\Shift\Entity\Shift;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Service\ShiftService;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemUpdateNotAllowedException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Exception\Task\TaskWorkOrderException;
use App\Task\Security\TaskPolicy;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class TaskTransitionService
{
    public function __construct(
        private TaskService $taskService,
        private TaskPolicy $policy,
        private EmployeeOwnershipPolicy $ownership,
        private TaskChecklistItemService $taskChecklistItemService,
        private ShiftService $shiftService,
        private LedgerEntryService $ledgerEntryService,
        private TaskStatusChangeService $taskStatusChangeService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function assign(
        int $taskId,
        int $shiftId,
        User $user,
        int $lastChangeId,
        bool $confirmPositionMismatch = false,
    ): void {
        $this->entityManager->wrapInTransaction(function () use (
            $taskId,
            $shiftId,
            $user,
            $confirmPositionMismatch,
            $lastChangeId,
        ): void {
            $shift = $this->shiftService->getById($shiftId, LockMode::PESSIMISTIC_READ);
            $this->shiftService->ensureOpen($shift);
            $task = $this->taskService->getById($taskId, LockMode::PESSIMISTIC_WRITE);
            $this->ensureLatestChange($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::NEW);

            $assignment = $shift->getEmployeeAssignment();
            if ($assignment->getDepartment()->getLocation()->getId() !== $task->getLocation()->getId()) {
                throw new TaskTransitionNotAllowedException('Задача и смена относятся к разным точкам');
            }

            $position = $task->getRequiredPosition();
            if (
                $position !== null
                && $position->getId() !== $assignment->getPosition()->getId()
                && !$confirmPositionMismatch
            ) {
                throw new TaskTransitionNotAllowedException('Подтвердите назначение сотруднику с другой должностью');
            }

            $task->assign($shift);
            $this->taskStatusChangeService->save($task, TaskStatus::NEW, $shift, $user);
        });
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function start(Task $task, User $user, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $lastChangeId): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureAssignedToUser($task, $user);
            $this->ensureStatus($task, TaskStatus::ASSIGNED);

            $task->start();
            $this->taskStatusChangeService->save($task, TaskStatus::ASSIGNED, $task->getShift(), $user);
        });
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function submit(Task $task, User $user, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $lastChangeId): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureAssignedToUser($task, $user);
            $this->ensureStatus($task, TaskStatus::IN_PROGRESS);

            if ($this->taskChecklistItemService->hasUncheckedItems($task)) {
                throw new TaskTransitionNotAllowedException('Перед сдачей отметьте все пункты чек-листа');
            }

            $task->submit();
            $this->taskStatusChangeService->save($task, TaskStatus::IN_PROGRESS, $task->getShift(), $user);
        });
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryTaskAlreadyRecordedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function accept(Task $task, User $user, int $lastChangeId, bool $confirmSelfAcceptance = false): void
    {
        $this->entityManager->wrapInTransaction(function () use (
            $task,
            $user,
            $lastChangeId,
            $confirmSelfAcceptance,
        ): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::SUBMITTED);

            if ($this->policy->isPerformer($task, $user) && !$confirmSelfAcceptance) {
                throw new TaskTransitionNotAllowedException('Подтвердите самостоятельную приёмку работы');
            }

            $task->accept();
            $this->ledgerEntryService->accrueForTask($task);

            $this->taskStatusChangeService->save($task, TaskStatus::SUBMITTED, $task->getShift(), $user);
        });
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function returnToWork(Task $task, User $user, string $comment, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $comment, $lastChangeId): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::SUBMITTED);

            $comment = mb_trim($comment);
            if ($comment === '') {
                throw new TaskTransitionNotAllowedException('Укажите причину возврата на доработку');
            }

            $task->returnToWork();
            $this->taskStatusChangeService->save($task, TaskStatus::SUBMITTED, $task->getShift(), $user, $comment);
        });
    }

    /**
     * Вызывать для заблокированных задач в транзакции закрытия смены.
     * @throws TaskTransitionNotAllowedException
     */
    public function release(Task $task, Shift $shift, User $user): void
    {
        $this->ensureAssignedToShift($task, $shift);
        if (!$shift->isClosed()) {
            throw new TaskTransitionNotAllowedException('Освободить задачу можно при закрытии смены');
        }
        $this->ensureStatus($task, TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS, TaskStatus::SUBMITTED);

        $previous = $task->getStatus();
        $task->release();
        $this->taskStatusChangeService->save($task, $previous, $shift, $user);
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function cancel(Task $task, User $user, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $lastChangeId): void {
            if ($task->getStatus() === TaskStatus::NEW) {
                $task = $this->taskService->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
                $this->ensureLatestChange($task, $lastChangeId);
                $this->ensureStatus($task, TaskStatus::NEW);
            } else {
                $task = $this->lockAssignedTask($task, $lastChangeId);
                $this->ensureStatus($task, TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS, TaskStatus::SUBMITTED);
            }

            $this->taskService->ensureOrderOpen($task);
            $previous = $task->getStatus();
            $task->cancel();
            $this->taskStatusChangeService->save($task, $previous, $task->getShift(), $user);
        });
    }

    /**
     * @throws LocationClosedException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     * @throws TaskWorkOrderException
     * @throws WorkOrderConflictException
     */
    public function reopen(int $id, ?User $user, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $user, $lastChangeId): void {
            $task = $this->taskService->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureLatestChange($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::CANCELLED);
            $this->taskService->loadAndValidateRelations(
                locationId: $task->getLocation()->getId(),
                workOrderId: $task->getWorkOrder()?->getId(),
            );

            $shift = $task->getShift();
            $task->reopen();
            $this->taskStatusChangeService->save($task, TaskStatus::CANCELLED, $shift, $user);
        });
    }

    /**
     * @throws TaskTransitionNotAllowedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     */
    private function lockAssignedTask(Task $task, int $lastChangeId): Task
    {
        $shiftId = $task->getShift()?->getId() ?? throw new TaskTransitionNotAllowedException('У задачи нет смены');
        $shift = $this->shiftService->getById($shiftId, LockMode::PESSIMISTIC_READ);
        $this->shiftService->ensureOpen($shift);
        $task = $this->taskService->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
        $this->ensureAssignedToShift($task, $shift);
        $this->ensureLatestChange($task, $lastChangeId);

        return $task;
    }

    /** @throws TaskTransitionNotAllowedException */
    private function ensureLatestChange(Task $task, int $lastChangeId): void
    {
        if ($this->taskStatusChangeService->getLatestId($task) !== $lastChangeId) {
            throw new TaskTransitionNotAllowedException('Статус задачи изменился. Обновите страницу');
        }
    }

    /** @throws TaskTransitionNotAllowedException */
    private function ensureAssignedToShift(Task $task, Shift $shift): void
    {
        if ($task->getShift()?->getId() !== $shift->getId()) {
            throw new TaskTransitionNotAllowedException('Задача больше не назначена на эту смену');
        }
    }

    /** @throws TaskTransitionNotAllowedException */
    private function ensureStatus(Task $task, TaskStatus ...$allowed): void
    {
        if (!in_array($task->getStatus(), $allowed, true)) {
            throw new TaskTransitionNotAllowedException(
                'Действие недоступно для задачи в статусе «' . $task->getStatus()->getTitle() . '»'
            );
        }
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskChecklistItemNotFoundException
     * @throws TaskChecklistItemUpdateNotAllowedException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function markChecklistItem(Task $task, int $itemId, User $user, bool $checked, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $itemId, $user, $checked, $lastChangeId): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureAssignedToUser($task, $user);
            $this->taskChecklistItemService->setChecked($task, $itemId, $user, $checked);
        });
    }

    /** @throws AccessDeniedException */
    private function ensureAssignedToUser(Task $task, User $user): void
    {
        if (!$this->ownership->isOwner($user, $task->getShift()?->getEmployee())) {
            throw new AccessDeniedException('Задача назначена другому сотруднику');
        }
    }
}
