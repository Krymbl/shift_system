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
use App\Organization\Service\LocationService;
use App\Organization\Service\PositionService;
use App\Payroll\Service\LedgerEntryService;
use App\Shift\Entity\Shift;
use App\Shift\Service\ShiftService;
use App\Task\Dto\TaskSaveDto;
use App\Task\Dto\TaskStatusChangeSaveDto;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\Task\TaskDeletionNotAllowedException;
use App\Task\Exception\Task\TaskHasRelatedDataException;
use App\Task\Exception\Task\TaskWorkOrderException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Exception\Task\TaskUpdateNotAllowedException;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeValidationException;
use App\Task\Repository\TaskRepository;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Enum\WorkOrderStatus;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Service\WorkOrderService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class TaskService
{
    public function __construct(
        private TaskRepository $repository,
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
     * @throws TaskWorkOrderException
     * @throws WorkOrderNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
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

            $serviceType = $dto->serviceType;

            $task = new Task(
                name: $dto->name,
                employeePaySnapshot: $dto->employeePay,
                location: $dto->location,
                createdBy: $createdBy,
                description: $dto->description,
                clientPriceSnapshot: $dto->clientPrice,
                deadlineAt: $dto->deadlineAt,
                workOrder: $dto->workOrder,
                serviceType: $serviceType,
                requiredPosition: $dto->requiredPosition,
            );

            $this->repository->save($task, flush: false);

            $position = 1;
            foreach ($dto->checklistItems as $checklistItem) {
                $this->checklistItemService->create($task, $checklistItem, $position++);
            }

            $this->recordStatusChange($task, null, null, $createdBy);

            return $task;
        });
    }

    /**
     * @throws TaskNotFoundException
     * @throws TaskWorkOrderException
     * @throws WorkOrderNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     * @throws TaskUpdateNotAllowedException
     * @throws TaskChecklistConflictException
     */
    public function update(int $id, TaskSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $dto): void {
            $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            $this->ensureCanUpdate($task, $dto);

            $this->ensureCanSave(
                location: $task->getLocation(),
                workOrder: $task->getWorkOrder(),
                requiredPosition: $task->getStatus()->allowsFullEditing() ? $dto->requiredPosition : null,
            );

            if ($task->getStatus()->allowsFullEditing()) {
                $this->updateChecklist($task, $dto);
                $task->setRequiredPosition($dto->requiredPosition);
            }

            $task->setName($dto->name);
            $task->setDescription($dto->description);
            $task->setDeadlineAt($dto->deadlineAt);
        });
    }

    /**
     * @throws TaskChecklistConflictException
     */
    private function updateChecklist(Task $task, TaskSaveDto $dto): void
    {
        $remaining = [];
        foreach ($task->getTaskChecklistItems() as $item) {
            $remaining[$item->getId()] = $item;
        }

        $position = 1;
        foreach ($dto->checklistItems as $itemDto) {
            if ($itemDto->id === null) {
                $this->checklistItemService->create($task, $itemDto, $position++);
                continue;
            }

            $item = $remaining[$itemDto->id] ?? throw new TaskChecklistConflictException();
            unset($remaining[$itemDto->id]);

            $this->checklistItemService->update($item, $itemDto, $position++);
        }

        foreach ($remaining as $item) {
            $this->checklistItemService->delete($item);
        }
    }

    /**
     * @throws TaskWorkOrderException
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

            if ($workOrder->getStatus() !== WorkOrderStatus::OPEN) {
                throw new TaskWorkOrderException('Заказ-наряд не открыт');
            }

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

    public function assign(Task $task, Shift $shift, User $user, bool $confirmPositionMismatch = false): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $shift, $user, $confirmPositionMismatch): void {
            $shift = $this->getOpenShift($shift);
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::NEW);

            $assignment = $shift->getEmployeeAssignment();
            if ($assignment->getDepartment()->getLocation()->getId() !== $task->getLocation()->getId()) {
                throw new TaskTransitionNotAllowedException('Задача и смена относятся к разным точкам.');
            }

            $position = $task->getRequiredPosition();
            if ($position !== null && $position->getId() !== $assignment->getPosition()->getId() && !$confirmPositionMismatch) {
                throw new TaskTransitionNotAllowedException('Подтвердите назначение сотруднику с другой должностью.');
            }

            $task->assign($shift);
            $this->recordStatusChange($task, TaskStatus::NEW, $shift, $user);
        });
    }

    public function start(Task $task, User $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user): void {
            $shift = $task->getShift() ?? throw new TaskTransitionNotAllowedException('У задачи нет назначенной смены.');
            $shift = $this->getOpenShift($shift);
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::ASSIGNED);
            $this->ensureAssignedToShift($task, $shift);

            $task->start();
            $this->recordStatusChange($task, TaskStatus::ASSIGNED, $shift, $user);
        });
    }

    public function submit(Task $task, User $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user): void {
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::IN_PROGRESS);

            $task->submit();
            $this->recordStatusChange($task, TaskStatus::IN_PROGRESS, $task->getShift(), $user);
        });
    }

    public function accept(Task $task, ?User $user = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user): void {
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::SUBMITTED);

            $task->accept();
            if ($task->getEmployeePaySnapshot() > 0) {
                $this->ledgerEntryService->accrueForTask($task);
            }

            $this->recordStatusChange($task, TaskStatus::SUBMITTED, $task->getShift(), $user);
        });
    }

    public function returnToWork(Task $task, User $user, string $comment): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $user, $comment): void {
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::SUBMITTED);

            $task->returnToWork();
            $this->recordStatusChange($task, TaskStatus::SUBMITTED, $task->getShift(), $user, trim($comment));
        });
    }

    /** Вызывать при закрытии смены в той же транзакции. */
    public function release(Task $task, Shift $shift, ?User $user = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($task, $shift, $user): void {
            $task = $this->getById($task->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureAssignedToShift($task, $shift);
            $shift = $task->getShift();
            if (!$shift->isClosed()) {
                throw new TaskTransitionNotAllowedException('Освободить задачу можно при закрытии смены.');
            }
            $this->ensureStatus($task, TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS, TaskStatus::SUBMITTED);

            $previous = $task->getStatus();
            $task->release();
            $this->recordStatusChange($task, $previous, $shift, $user);
        });
    }

    public function cancel(int $id, User $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $user): void {
            $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::NEW, TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS, TaskStatus::SUBMITTED);

            $previous = $task->getStatus();
            $task->cancel();
            $this->recordStatusChange($task, $previous, $task->getShift(), $user);
        });
    }

    public function reopen(int $id, ?User $user = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $user): void {
            $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureStatus($task, TaskStatus::CANCELLED);

            $shift = $task->getShift();
            $task->reopen();
            $this->recordStatusChange($task, TaskStatus::CANCELLED, $shift, $user);
        });
    }

    /** @throws TaskTransitionNotAllowedException */
    private function getOpenShift(Shift $shift): Shift
    {
        $shift = $this->shiftService->getById($shift->getId(), LockMode::PESSIMISTIC_READ);
        if ($shift === null || !$shift->isOpen()) {
            throw new TaskTransitionNotAllowedException('Для этого действия нужна открытая смена.');
        }

        return $shift;
    }

    /** @throws TaskTransitionNotAllowedException */
    private function ensureAssignedToShift(Task $task, Shift $shift): void
    {
        if ($task->getShift()?->getId() !== $shift->getId()) {
            throw new TaskTransitionNotAllowedException('Задача больше не назначена на эту смену.');
        }
    }

    /** @throws TaskTransitionNotAllowedException */
    private function ensureStatus(Task $task, TaskStatus ...$allowed): void
    {
        if (!in_array($task->getStatus(), $allowed, true)) {
            throw new TaskTransitionNotAllowedException(
                'Действие недоступно для задачи в статусе «'.$task->getStatus()->getTitle().'».'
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

                if ($task->getStatus() !== TaskStatus::NEW || $this->statusChangeService->wasAssigned($task)) {
                    throw new TaskDeletionNotAllowedException('Удалить можно только новую задачу, которая ещё не назначалась на смену.');
                }

                $this->repository->remove($task, flush: false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new TaskHasRelatedDataException($e);
        }
    }

    /** @throws TaskNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null): Task
    {
        return $this->repository->find($id, $lockMode)
            ?? throw new TaskNotFoundException();
    }

    /** @return list<Task> */
    public function getAll(): array
    {
        return $this->repository->findBy([], [
            'name' => 'ASC',
            'id' => 'ASC',
        ]);
    }

    /** @throws TaskUpdateNotAllowedException */
    private function ensureCanUpdate(Task $task, TaskSaveDto $dto): void
    {
        $status = $task->getStatus();
        if (!$status->allowsEditing()) {
            throw new TaskUpdateNotAllowedException('Редактирование недоступно для задачи в статусе «'.$status->getTitle().'».');
        }

        if ($status->allowsFullEditing()) {
            return;
        }

        if ($task->getRequiredPosition()?->getId() !== $dto->requiredPosition?->getId()) {
            throw new TaskUpdateNotAllowedException('После назначения задачи нельзя менять рекомендуемую должность.');
        }

        $items = [];
        foreach ($task->getTaskChecklistItems() as $item) {
            $items[$item->getId()] = [$item->getPosition(), $item->getText()];
        }

        $submitted = [];
        foreach ($dto->checklistItems as $row) {
            if ($row->id !== null) {
                $submitted[$row->id] = [$row->position, $row->text];
            }
        }

        ksort($items);
        ksort($submitted);
        if (count($submitted) !== count($dto->checklistItems) || $items !== $submitted) {
            throw new TaskUpdateNotAllowedException('После назначения задачи нельзя менять состав, порядок или текст чек-листа.');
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
}
