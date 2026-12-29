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
use App\Shift\Entity\Shift;
use App\Task\Dto\Filter\TaskFilterDto;
use App\Task\Dto\TaskSaveDto;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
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
use Doctrine\ORM\Tools\Pagination\WindowPage;

final readonly class TaskService
{
    public function __construct(
        private TaskRepository $repository,
        private TaskPolicy $policy,
        private ServiceTypeService $serviceTypeService,
        private LocationService $locationService,
        private PositionService $positionService,
        private WorkOrderService $workOrderService,
        private TaskChecklistItemService $taskChecklistItemService,
        private TaskStatusChangeService $taskStatusChangeService,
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
            $serviceType = null;
            if ($dto->serviceTypeId !== null) {
                $serviceType = $this->serviceTypeService->getById($dto->serviceTypeId, LockMode::PESSIMISTIC_READ);
                $this->serviceTypeService->ensureNotArchived($serviceType);
            }

            $relations = $this->loadAndValidateRelations(
                locationId: $dto->locationId,
                workOrderId: $dto->workOrderId,
                requiredPositionId: $dto->requiredPositionId,
            );

            return $this->persistTask(
                $dto,
                $createdBy,
                $relations['location'],
                $relations['workOrder'],
                $serviceType,
                $relations['requiredPosition'],
            );
        });
    }

    /**
     * @param TaskSaveDto[] $tasks
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     * @throws ServiceTypeArchivedException
     * @throws ServiceTypeNotFoundException
     */
    public function createForNewOrder(WorkOrder $order, array $tasks, User $createdBy): void
    {
        $serviceIds = array_filter(array_column($tasks, 'serviceTypeId'));
        $positionIds = array_filter(array_column($tasks, 'requiredPositionId'));
        $services = $this->serviceTypeService->getActiveByIdsForRead($serviceIds);
        $positions = $this->positionService->getActiveByIdsForRead($positionIds);

        foreach ($tasks as $dto) {
            $this->persistTask(
                $dto,
                $createdBy,
                $order->getLocation(),
                $order,
                $dto->serviceTypeId === null ? null : $services[$dto->serviceTypeId],
                $dto->requiredPositionId === null ? null : $positions[$dto->requiredPositionId],
            );
        }
    }

    private function persistTask(
        TaskSaveDto $dto,
        User $createdBy,
        Location $location,
        ?WorkOrder $workOrder,
        ?ServiceType $serviceType,
        ?Position $requiredPosition,
    ): Task {
        $task = new Task(
            name: $dto->name,
            employeePaySnapshot: $dto->employeePay,
            location: $location,
            createdBy: $createdBy,
            description: $dto->description,
            clientPriceSnapshot: $dto->clientPrice,
            durationMinutes: $dto->getDurationMinutes(),
            workOrder: $workOrder,
            serviceType: $serviceType,
            requiredPosition: $requiredPosition,
        );

        $this->repository->save($task, flush: false);

        $this->taskChecklistItemService->createAll($task, $dto->checklistItems);

        $this->taskStatusChangeService->save($task, null, null, $createdBy);

        return $task;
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

            $relations = $this->loadAndValidateRelations(
                locationId: $task->getLocation()->getId(),
                workOrderId: $task->getWorkOrder()?->getId(),
                requiredPositionId: $fullEditing ? $dto->requiredPositionId : null,
            );

            if ($fullEditing) {
                $this->taskChecklistItemService->synchronize(
                    $task,
                    $dto->checklistItems,
                    $dto->removedChecklistItemIds,
                );
                $task->setRequiredPosition($relations['requiredPosition']);
                $task->setDurationMinutes($dto->getDurationMinutes());
            } else {
                $task->setDeadlineAt($dto->deadlineAt);
            }

            $task->setName($dto->name);
            $task->setDescription($dto->description);
        });
    }

    /**
     * @throws TaskWorkOrderException
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     * @return array{location: Location, workOrder: ?WorkOrder, requiredPosition: ?Position}
     */
    public function loadAndValidateRelations(
        int $locationId,
        ?int $workOrderId = null,
        ?int $requiredPositionId = null,
    ): array {
        $workOrder = null;
        $requiredPosition = null;
        $location = $this->locationService->getById(
            $locationId,
            LockMode::PESSIMISTIC_READ,
        );
        $this->locationService->ensureOpen($location);

        if ($workOrderId !== null) {
            $workOrder = $this->workOrderService->getById(
                $workOrderId,
                LockMode::PESSIMISTIC_READ,
            );

            $this->workOrderService->ensureOpen($workOrder);

            if ($workOrder->getLocation()->getId() !== $location->getId()) {
                throw new TaskWorkOrderException('Задача и заказ-наряд должны относиться к одной точке');
            }
        }

        if ($requiredPositionId !== null) {
            $requiredPosition = $this->positionService->getById(
                $requiredPositionId,
                LockMode::PESSIMISTIC_READ,
            );
            $this->positionService->ensureNotArchived($requiredPosition);
        }

        return [
            'location' => $location,
            'workOrder' => $workOrder,
            'requiredPosition' => $requiredPosition,
        ];
    }

    /**
     * @throws TaskDeletionNotAllowedException
     * @throws TaskHasRelatedDataException
     * @throws TaskNotFoundException
     */
    public function delete(int $id, ?int $lastChangeId = null): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $lastChangeId): void {
                $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

                $this->ensureOrderOpen($task);
                if ($lastChangeId !== null && $this->taskStatusChangeService->getLatestId($task) !== $lastChangeId) {
                    throw new TaskDeletionNotAllowedException('Статус задачи изменился. Обновите страницу');
                }
                if (!$this->policy->canDelete($task)) {
                    throw new TaskDeletionNotAllowedException(
                        'Удалить можно только новую задачу, которая ещё не назначалась на смену'
                    );
                }

                $this->repository->remove($task, flush: false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new TaskHasRelatedDataException($e);
        }
    }

    /** @throws WorkOrderConflictException|WorkOrderNotFoundException */
    public function ensureOrderOpen(Task $task): void
    {
        $id = $task->getWorkOrder()?->getId();
        if ($id !== null) {
            $this->workOrderService->ensureOpen($this->workOrderService->getById($id, LockMode::PESSIMISTIC_READ));
        }
    }

    /** @throws TaskNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withChecklistItems = false): Task
    {
        if (!$withChecklistItems) {
            return $this->repository->find($id, $lockMode) ?? throw new TaskNotFoundException();
        }

        if ($lockMode !== null) {
            $this->repository->find($id, $lockMode) ?? throw new TaskNotFoundException();
        }

        return $this->repository->findByIdWithChecklistItems($id) ?? throw new TaskNotFoundException();
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(?array $locationIds, int $page, TaskFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByLocationIds($locationIds, $page, $filters);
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

    public function getDashboardPage(int $locationId, TaskStatus $status, int $limit): WindowPage
    {
        return $this->repository->findDashboardPage($locationId, $status, $limit);
    }

    /**
     * @param list<Shift> $shifts
     * @return array<int, int>
     */
    public function countAcceptedByShifts(array $shifts): array
    {
        return $this->repository->countAcceptedByShifts($shifts);
    }

    /** @return list<Task> */
    public function getUnfinishedByShiftWithChecklist(Shift $shift): array
    {
        return $this->repository->findUnfinishedByShiftWithChecklist($shift);
    }

    public function getPageByUser(User $user, int $page, TaskFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByUser($user, $page, $filters);
    }

    /** @return list<Task> */
    public function getUnfinishedByShift(Shift $shift, ?LockMode $lockMode = null, ?int $limit = null): array
    {
        return $this->repository->findUnfinishedByShifts([$shift], $lockMode, limit: $limit);
    }

    /**
     * @param list<Shift> $shifts
     * @return array<int, list<Task>>
     * @throws TaskTransitionNotAllowedException
     */
    public function getUnfinishedGroupedByShift(array $shifts, bool $withWorkOrder = false): array
    {
        $tasks = $this->repository->findUnfinishedByShifts($shifts, withWorkOrder: $withWorkOrder);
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
        return $this->repository->hasTasksExcludingStatuses($location, ...TaskRepository::FINISHED_STATUSES);
    }

    public function hasUnfinishedForWorkOrder(WorkOrder $order): bool
    {
        return $this->repository->hasTasksExcludingStatuses($order, ...TaskRepository::FINISHED_STATUSES);
    }

    public function hasNonCancelledForWorkOrder(WorkOrder $order): bool
    {
        return $this->repository->hasTasksExcludingStatuses($order, TaskStatus::CANCELLED);
    }

    public function getAcceptedTotalByWorkOrder(WorkOrder $order): int
    {
        return $this->repository->findAcceptedTotalByWorkOrder($order);
    }

    /** @return list<Task> */
    public function getAllByWorkOrder(WorkOrder $order, bool $withEmployee = false): array
    {
        return $this->repository->findByWorkOrders([$order], $withEmployee);
    }

    /**
     * @param list<WorkOrder> $orders
     * @return array<int, list<Task>>
     */
    public function getGroupedByWorkOrder(array $orders): array
    {
        $groups = [];
        foreach ($this->repository->findByWorkOrders($orders) as $task) {
            $groups[$task->getWorkOrder()->getId()][] = $task;
        }

        return $groups;
    }

    public function countUnfinishedAtLocation(Location $location): int
    {
        return $this->repository->countUnfinishedAtLocation($location);
    }

    /**
     * @param list<WorkOrder> $orders
     * @return array<int, array{total: int, completed: int, estimated: int, counts: array<string, int>}>
     */
    public function summarizeByWorkOrders(array $orders): array
    {
        return $this->repository->summarizeByWorkOrders($orders);
    }
}
