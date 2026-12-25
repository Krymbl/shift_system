<?php

declare(strict_types=1);

namespace App\WorkOrder\Service;

use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Service\ClientService;
use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Service\LocationService;
use App\Task\Service\TaskService;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Dto\WorkOrderDetailsDto;
use App\WorkOrder\Dto\WorkOrderSaveDto;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Enum\PaymentMethod;
use App\WorkOrder\Enum\WorkOrderStatus;
use App\WorkOrder\Exception\WorkObject\WorkObjectNotFoundException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Repository\WorkOrderRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WorkOrderService
{
    public function __construct(
        private WorkObjectService $workObjectService,
        private ClientService $clientService,
        #[Autowire(lazy: true)]
        private WorkOrderProductService $workOrderProductService,
        #[Autowire(lazy: true)]
        private TaskService $taskService,
        private WorkOrderRepository $repository,
        private LocationService $locationService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ClientNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws WorkObjectNotFoundException
     * @throws WorkOrderConflictException
     */
    public function create(WorkOrderSaveDto $dto, User $createdBy): WorkOrder
    {
        return $this->entityManager->wrapInTransaction(function () use ($dto, $createdBy): WorkOrder {
            $location = $this->locationService->getById($dto->locationId, LockMode::PESSIMISTIC_READ);
            $this->locationService->ensureOpen($location);
            if ($dto->workObjectId !== null) {
                $object = $this->workObjectService->getById($dto->workObjectId, LockMode::PESSIMISTIC_READ);
                if ($object->isArchived()) {
                    throw new WorkOrderConflictException('Объект архивирован');
                }
                if ($dto->clientId !== $object->getClient()->getId()) {
                    throw new WorkOrderConflictException('У объекта другой владелец');
                }
                $order = WorkOrder::forWorkObject($location, $createdBy, $object, $dto->visitInfo);
            } elseif ($dto->clientId !== null) {
                $client = $this->clientService->getById($dto->clientId, LockMode::PESSIMISTIC_READ);
                $order = WorkOrder::forClient($location, $createdBy, $client, $dto->visitInfo);
            } else {
                $order = WorkOrder::anonymous($location, $createdBy, $dto->visitInfo);
            }
            $this->repository->save($order, false);

            return $order;
        });
    }

    /**
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     */
    public function update(int $id, WorkOrderSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $dto): void {
            $order = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureOpen($order);
            $order->setVisitInfo($dto->visitInfo);
        });
    }

    /**
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     */
    public function close(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $order = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureOpen($order);
            if ($this->taskService->hasUnfinishedForWorkOrder($order)) {
                throw new WorkOrderConflictException('Сначала завершите или отмените задачи заказа');
            }

            $order->close($actor, $this->getCurrentTotal($order));
        });
    }

    /**
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     */
    public function cancel(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $order = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureOpen($order);
            if ($this->taskService->hasNonCancelledForWorkOrder($order)) {
                throw new WorkOrderConflictException('У заказа остались неотменённые задачи');
            }
            $order->cancel($actor);
        });
    }

    /**
     * @throws WorkOrderConflictException
     * @throws WorkOrderNotFoundException
     */
    public function pay(int $id, PaymentMethod $method): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $method): void {
            $order = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            if ($order->getStatus() !== WorkOrderStatus::CLOSED || $order->getPaidAt() !== null) {
                throw new WorkOrderConflictException('Оплатить можно только закрытый неоплаченный заказ');
            }
            $order->pay($method);
        });
    }

    /** @throws WorkOrderNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withRelations = false): WorkOrder
    {
        $order = $withRelations && $lockMode === null
            ? $this->repository->findByIdWithRelations($id)
            : $this->repository->find($id, $lockMode);

        return $order ?? throw new WorkOrderNotFoundException();
    }

    /** @throws WorkOrderNotFoundException */
    public function getByIdForUser(int $id, User $user): WorkOrder
    {
        return $this->repository->findByIdWithRelations($id, $user) ?? throw new WorkOrderNotFoundException();
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(?array $locationIds, int $page, WorkOrderFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByLocationIds($locationIds, $page, $filters);
    }

    /** @throws WorkOrderConflictException */
    public function ensureOpen(WorkOrder $workOrder): void
    {
        if ($workOrder->getStatus() !== WorkOrderStatus::OPEN) {
            throw new WorkOrderConflictException('Заказ-наряд уже закрыт или отменён');
        }
    }

    public function getPageByUser(User $user, int $page, WorkOrderFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByUser($user, $page, $filters);
    }

    public function hasUnfinishedAtLocation(Location $location): bool
    {
        return $this->repository->hasUnfinishedAtLocation($location);
    }

    public function getDetails(WorkOrder $order): WorkOrderDetailsDto
    {
        return new WorkOrderDetailsDto(
            order: $order,
            tasks: $this->taskService->getAllByWorkOrder($order),
            workOrderProducts: $this->workOrderProductService->getAllByWorkOrder($order),
            total: match ($order->getStatus()) {
                WorkOrderStatus::OPEN => $this->getCurrentTotal($order),
                WorkOrderStatus::CLOSED => $order->getFinalPriceSnapshot(),
                WorkOrderStatus::CANCELLED => null,
            },
        );
    }

    private function getCurrentTotal(WorkOrder $order): int
    {
        return $this->taskService->getAcceptedTotalByWorkOrder($order)
            + $this->workOrderProductService->getTotalByWorkOrder($order);
    }
}
