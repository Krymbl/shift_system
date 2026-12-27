<?php

declare(strict_types=1);

namespace App\Task\Service;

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
    private const array FINISHED_STATUSES = [
        TaskStatus::ACCEPTED,
        TaskStatus::CANCELLED
    ];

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

            $task = new Task(
                name: $dto->name,
                employeePaySnapshot: $dto->employeePay,
                location: $relations['location'],
                createdBy: $createdBy,
                description: $dto->description,
                clientPriceSnapshot: $dto->clientPrice,
                deadlineAt: $dto->deadlineAt,
                workOrder: $relations['workOrder'],
                serviceType: $serviceType,
                requiredPosition: $relations['requiredPosition'],
            );

            $this->repository->save($task, flush: false);

            $this->taskChecklistItemService->createAll($task, $dto->checklistItems);

            $this->taskStatusChangeService->save($task, null, null, $createdBy);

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
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new TaskHasRelatedDataException($e);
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

    public function getPageByUser(User $user, int $page, TaskFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByUser($user, $page, $filters);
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

    public function getAcceptedTotalByWorkOrder(WorkOrder $order): int
    {
        return $this->repository->findAcceptedTotalByWorkOrder($order);
    }

    /** @return list<Task> */
    public function getAllByWorkOrder(WorkOrder $order): array
    {
        return $this->repository->findAllByWorkOrder($order);
    }
}
