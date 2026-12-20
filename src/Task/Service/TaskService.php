<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Service\ServiceTypeService;
use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\Organization\Entity\Position;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Security\EmployeeOwnershipPolicy;
use App\Organization\Service\LocationService;
use App\Organization\Service\PositionService;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryTaskAlreadyRecordedException;
use App\Payroll\Service\LedgerEntryService;
use App\Shift\Entity\Shift;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Service\ShiftService;
use App\Task\Dto\TaskSaveDto;
use App\Task\Dto\TaskStatusChangeSaveDto;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemUpdateNotAllowedException;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeValidationException;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\Task\TaskDeletionNotAllowedException;
use App\Task\Exception\Task\TaskHasRelatedDataException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Exception\Task\TaskUpdateNotAllowedException;
use App\Task\Exception\Task\TaskWorkOrderException;
use App\Task\Repository\TaskRepository;
use App\Task\Security\TaskPolicy;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Service\WorkOrderService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class TaskService
{
    private const array FINISHED_STATUSES = [
        TaskStatus::ACCEPTED,
        TaskStatus::CANCELLED
    ];

    public function __construct(
        private TaskRepository $repository,
        private TaskPolicy $policy,
        private EmployeeOwnershipPolicy $ownership,
        private ServiceTypeService $serviceTypeService,
        private LocationService $locationService,
        private PositionService $positionService,
        private WorkOrderService $workOrderService,
        private TaskChecklistItemService $checklistItemService,
        private ShiftService $shiftService,
        private LedgerEntryService $ledgerEntryService,
        private TaskStatusChangeService $statusChangeService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     * @throws ServiceTypeArchivedException
     * @throws ServiceTypeNotFoundException
     * @throws TaskWorkOrderException
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     */
    public function create(TaskSaveDto $dto, User $createdBy): Task
    {
        return $this->entityManager->wrapInTransaction(function () use ($dto, $createdBy): Task {
            $this->ensureCanSave(
                location: $dto->location,
                workOrder: $dto->workOrder,
                serviceType: $dto->serviceType,
                requiredPosition: $dto->requiredPosition,
            );

            $task = new Task(
                name: $dto->name,
                employeePaySnapshot: $dto->employeePay,
                location: $dto->location,
                createdBy: $createdBy,
                description: $dto->description,
                clientPriceSnapshot: $dto->clientPrice,
                deadlineAt: $dto->deadlineAt,
                workOrder: $dto->workOrder,
                serviceType: $dto->serviceType,
                requiredPosition: $dto->requiredPosition,
            );

            $this->repository->save($task, flush: false);

            $this->checklistItemService->createAll($task, $dto->getChecklistItemsInPositionOrder());

            $this->recordStatusChange($task, null, null, $createdBy);

            return $task;
        });
    }

    /**
     * @throws TaskNotFoundException
     * @throws TaskWorkOrderException
     * @throws WorkOrderConflictException
     * @throws LocationClosedException
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     * @throws TaskUpdateNotAllowedException
     * @throws TaskChecklistConflictException
     */
    public function update(Task $task, TaskSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $dto): void {
            $fullEditing = $task->getStatus()->allowsFullEditing();
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE, withChecklistItems: $fullEditing);
            $this->ensureCanUpdate($task, $fullEditing);

            $this->ensureCanSave(
                location: $task->getLocation(),
                workOrder: $task->getWorkOrder(),
                requiredPosition: $fullEditing ? $dto->requiredPosition : null,
            );

            if ($fullEditing) {
                $this->checklistItemService->synchronize(
                    $task,
                    $dto->getChecklistItemsInPositionOrder(),
                    $dto->removedChecklistItemIds,
                );
                $task->setRequiredPosition($dto->requiredPosition);
            }

            $task->setName($dto->name);
            $task->setDescription($dto->description);
            $task->setDeadlineAt($dto->deadlineAt);
        });
    }

    /**
     * @throws TaskWorkOrderException
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     */
    private function ensureCanSave(
        Location $location,
        ?WorkOrder $workOrder = null,
        ?ServiceType $serviceType = null,
        ?Position $requiredPosition = null,
    ): void {
        $location = $this->locationService->getById(
            $location->getId(),
            LockMode::PESSIMISTIC_READ,
        );
        $this->locationService->ensureOpen($location);

        if ($workOrder !== null) {
            $workOrder = $this->workOrderService->getById(
                $workOrder->getId(),
                LockMode::PESSIMISTIC_READ,
            );

            $this->workOrderService->ensureOpen($workOrder);

            if ($workOrder->getLocation()->getId() !== $location->getId()) {
                throw new TaskWorkOrderException('Задача и заказ-наряд должны относиться к одной точке');
            }
        }

        if ($serviceType !== null) {
            $serviceType = $this->serviceTypeService->getById(
                $serviceType->getId(),
                withChecklistItems: false,
                lockMode: LockMode::PESSIMISTIC_READ,
            );
            $this->serviceTypeService->ensureNotArchived($serviceType);
        }

        if ($requiredPosition !== null) {
            $requiredPosition = $this->positionService->getById(
                $requiredPosition->getId(),
                LockMode::PESSIMISTIC_READ,
            );
            $this->positionService->ensureActive($requiredPosition);
        }
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    public function assign(Task $task, Shift $shift, User $user, int $lastChangeId, bool $confirmPositionMismatch = false): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $shift, $user, $confirmPositionMismatch, $lastChangeId): void {
            $shift = $this->shiftService->getById($shift->getId(), LockMode::PESSIMISTIC_READ);
            $this->shiftService->ensureOpen($shift);
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureCurrentChange($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::NEW);

            $assignment = $shift->getEmployeeAssignment();
            if ($assignment->getDepartment()->getLocation()->getId() !== $task->getLocation()->getId()) {
                throw new TaskTransitionNotAllowedException('Задача и смена относятся к разным точкам');
            }

            $position = $task->getRequiredPosition();
            if ($position !== null && $position->getId() !== $assignment->getPosition()->getId() && !$confirmPositionMismatch) {
                throw new TaskTransitionNotAllowedException('Подтвердите назначение сотруднику с другой должностью');
            }

            $task->assign($shift);
            $this->recordStatusChange($task, TaskStatus::NEW, $shift, $user);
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
            $this->recordStatusChange($task, TaskStatus::ASSIGNED, $task->getShift(), $user);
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

            if ($this->checklistItemService->hasUncheckedItems($task)) {
                throw new TaskTransitionNotAllowedException('Перед сдачей отметьте все пункты чек-листа');
            }

            $task->submit();
            $this->recordStatusChange($task, TaskStatus::IN_PROGRESS, $task->getShift(), $user);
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
    public function accept(Task $task, ?User $user, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $lastChangeId): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::SUBMITTED);

            $task->accept();
            if ($task->getEmployeePaySnapshot() > 0) {
                $this->ledgerEntryService->accrueForTask($task);
            }

            $this->recordStatusChange($task, TaskStatus::SUBMITTED, $task->getShift(), $user);
        });
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskStatusChangeValidationException
     * @throws TaskTransitionNotAllowedException
     */
    public function returnToWork(Task $task, User $user, string $comment, int $lastChangeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $comment, $lastChangeId): void {
            $task = $this->lockAssignedTask($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::SUBMITTED);

            $task->returnToWork();
            $this->recordStatusChange($task, TaskStatus::SUBMITTED, $task->getShift(), $user, trim($comment));
        });
    }

    /**
     * @noinspection PhpDocMissingThrowsInspection
     * Вызывать для заблокированных задач в транзакции закрытия смены.
     * @throws TaskTransitionNotAllowedException
     */
    public function release(Task $task, Shift $shift, ?User $user = null): void
    {
        $this->ensureAssignedToShift($task, $shift);
        if (!$shift->isClosed()) {
            throw new TaskTransitionNotAllowedException('Освободить задачу можно при закрытии смены');
        }
        $this->ensureStatus($task, TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS, TaskStatus::SUBMITTED);

        $previous = $task->getStatus();
        $task->release();
        /** @noinspection PhpUnhandledExceptionInspection */
        $this->recordStatusChange($task, $previous, $shift, $user);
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
                $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
                $this->ensureCurrentChange($task, $lastChangeId);
                $this->ensureStatus($task, TaskStatus::NEW);
            } else {
                $task = $this->lockAssignedTask($task, $lastChangeId);
                $this->ensureStatus($task, TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS, TaskStatus::SUBMITTED);
            }

            $previous = $task->getStatus();
            $task->cancel();
            $this->recordStatusChange($task, $previous, $task->getShift(), $user);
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
            $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureCurrentChange($task, $lastChangeId);
            $this->ensureStatus($task, TaskStatus::CANCELLED);
            $this->ensureCanSave($task->getLocation(), $task->getWorkOrder());

            $shift = $task->getShift();
            $task->reopen();
            $this->recordStatusChange($task, TaskStatus::CANCELLED, $shift, $user);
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
        $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
        $this->ensureAssignedToShift($task, $shift);
        $this->ensureCurrentChange($task, $lastChangeId);

        return $task;
    }

    /** @throws TaskTransitionNotAllowedException */
    private function ensureCurrentChange(Task $task, int $lastChangeId): void
    {
        if ($this->statusChangeService->getLatestId($task) !== $lastChangeId) {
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
     * @throws TaskDeletionNotAllowedException
     * @throws TaskHasRelatedDataException
     * @throws TaskNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

                if (!$this->policy->canDelete($task)) {
                    throw new TaskDeletionNotAllowedException('Удалить можно только новую задачу, которая ещё не назначалась на смену');
                }

                $this->repository->remove($task, flush: false);
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (ForeignKeyConstraintViolationException $e) {
            throw new TaskHasRelatedDataException($e);
        }
    }

    /** @throws TaskNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withChecklistItems = false): Task
    {
        if (!$withChecklistItems || $lockMode !== null) {
            $task = $this->repository->find($id, $lockMode) ?? throw new TaskNotFoundException();
            if (!$withChecklistItems) {
                return $task;
            }
        }

        return $this->repository->findByIdWithChecklistItems($id) ?? throw new TaskNotFoundException();
    }

    /**
     * @param list<int>|null $locationIds null — все точки, [] — ни одной
     * @return list<Task>
     */
    public function getAllByLocationIds(?array $locationIds): array
    {
        return $this->repository->findAllByLocationIds($locationIds);
    }

    /** @throws TaskUpdateNotAllowedException */
    private function ensureCanUpdate(Task $task, bool $fullEditing): void
    {
        $status = $task->getStatus();
        if (!$status->allowsEditing()) {
            throw new TaskUpdateNotAllowedException(
                'Редактирование недоступно для задачи в статусе «' . $status->getTitle() . '»'
            );
        }

        if ($fullEditing !== $status->allowsFullEditing()) {
            throw new TaskUpdateNotAllowedException('Статус задачи изменился. Обновите страницу');
        }
    }

    /**
     * @throws TaskStatusChangeValidationException
     */
    private function recordStatusChange(
        Task $task,
        ?TaskStatus $fromStatus,
        ?Shift $shift,
        ?User $changedBy,
        ?string $comment = null,
    ): void {
        $taskStatusChange = new TaskStatusChangeSaveDto();
        $taskStatusChange->task = $task;
        $taskStatusChange->fromStatus = $fromStatus;
        $taskStatusChange->toStatus = $task->getStatus();
        $taskStatusChange->shift = $shift;
        $taskStatusChange->changedBy = $changedBy;
        $taskStatusChange->comment = $comment;

        $this->statusChangeService->create($taskStatusChange, flush: false);
    }

    /** @return list<Task> */
    public function getAllByUser(User $user): array
    {
        return $this->repository->findAllByUser($user);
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
            $this->checklistItemService->setChecked($task, $itemId, $user, $checked);
        });
    }

    /** @throws AccessDeniedException */
    private function ensureAssignedToUser(Task $task, User $user): void
    {
        if (!$this->ownership->isOwner($user, $task->getShift()?->getEmployee())) {
            throw new AccessDeniedException('Задача назначена другому сотруднику');
        }
    }

    /** @return list<Task> */
    public function getUnfinishedByShift(Shift $shift, ?LockMode $lockMode = null): array
    {
        return $this->repository->findUnfinishedByShifts([$shift], $lockMode);
    }

    /**
     * @param list<Shift> $shifts
     * @return array<int, list<Task>>
     * @throws TaskTransitionNotAllowedException
     */
    public function getUnfinishedGroupedByShift(array $shifts): array
    {
        $tasks = $this->repository->findUnfinishedByShifts($shifts);
        $byShift = [];
        foreach ($tasks as $task) {
            $shiftId = $task->getShift()?->getId()
                ?? throw new TaskTransitionNotAllowedException('Задача больше не назначена на смену');
            $byShift[$shiftId][] = $task;
        }

        return $byShift;
    }

    public function hasUnfinishedAtLocation(Location $location): bool
    {
        return $this->repository->hasTasksExcludingStatuses($location, ...self::FINISHED_STATUSES);
    }

    public function hasUnfinishedForWorkOrder(WorkOrder $order): bool
    {
        return $this->repository->hasTasksExcludingStatuses($order, ...self::FINISHED_STATUSES);
    }

    public function hasNonCancelledForWorkOrder(WorkOrder $order): bool
    {
        return $this->repository->hasTasksExcludingStatuses($order, TaskStatus::CANCELLED);
    }

    public function getAcceptedTotalByWorkOrder(WorkOrder $order): string
    {
        return $this->repository->findAcceptedTotalByWorkOrder($order);
    }

    /** @return list<Task> */
    public function getAllByWorkOrder(WorkOrder $order): array
    {
        return $this->repository->findAllByWorkOrder($order);
    }
}
