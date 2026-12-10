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
use App\Task\Dto\TaskSaveDto;
use App\Task\Entity\Task;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\Task\TaskHasRelatedDataException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskUpdateNotAllowedException;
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
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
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

            foreach ($dto->checklistItems as $checklistItem) {
                $this->checklistItemService->create($task, $checklistItem);
            }
            // TODO: Записать создание задачи в историю при подключении Workflow.

            return $task;
        });
    }

    /**
     * @throws TaskNotFoundException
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

        foreach ($dto->checklistItems as $itemDto) {
            if ($itemDto->id === null) {
                $this->checklistItemService->create($task, $itemDto);
                continue;
            }

            $item = $remaining[$itemDto->id] ?? throw new TaskChecklistConflictException();
            unset($remaining[$itemDto->id]);

            $this->checklistItemService->update($item, $itemDto);
        }

        foreach ($remaining as $item) {
            $this->checklistItemService->delete($item);
        }
    }

    /**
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
            ) ?? throw new WorkOrderNotFoundException();

            if ($workOrder->getStatus() !== WorkOrderStatus::OPEN) {
                throw new \DomainException('Заказ-наряд не открыт');
            }

            if ($workOrder->getLocation()->getId() !== $location->getId()) {
                throw new \DomainException('Задача и заказ-наряд должны относиться к одной точке');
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

    public function assign(Task $task, Shift $shift): void
    {
        // TODO: Назначение через Workflow с проверкой смены, точки и должности.
        throw new \LogicException('Назначение задачи пока не реализовано');
    }

    public function accept(Task $task): void
    {
        // TODO: Приёмка через Workflow, запись истории и начисление оплаты.
        throw new \LogicException('Приёмка задачи пока не реализована');
    }

    public function close(int $id): void
    {
        // TODO: Определить, какой переход вызывает действие close.
        // В Task есть два разных исхода: accept и cancel.
        throw new \LogicException('Закрытие задачи пока не реализовано');
    }

    public function reopen(int $id): void
    {
        // TODO: Переход cancelled -> new через Workflow.
        throw new \LogicException('Повторное открытие задачи пока не реализовано');
    }

    /**
     * @throws TaskHasRelatedDataException
     * @throws TaskNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $task = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

                // TODO: Проверить допустимость удаления по истории назначений.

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
}
