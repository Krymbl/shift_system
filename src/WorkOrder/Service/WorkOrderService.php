<?php

declare(strict_types=1);

namespace App\WorkOrder\Service;

use App\Customer\Entity\Client;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Service\ClientService;
use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Service\LocationService;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\Task\Service\TaskService;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Dto\WorkOrderDetailsDto;
use App\WorkOrder\Dto\WorkOrderSaveDto;
use App\WorkOrder\Entity\WorkObject;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Enum\PaymentMethod;
use App\WorkOrder\Enum\WorkOrderStatus;
use App\WorkOrder\Exception\WorkObject\WorkObjectNotFoundException;
use App\WorkOrder\Exception\WorkOrder\ProductPriceChangedException;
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
     * @throws ProductPriceChangedException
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
            $this->taskService->createForNewOrder($order, $dto->tasks, $createdBy);
            $this->workOrderProductService->createForNewOrder($order, $dto->products);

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

            $products = $this->workOrderProductService->getTotalsByWorkOrderIds([$id]);
            if (!isset($products[$id]) && !$this->taskService->hasNonCancelledForWorkOrder($order)) {
                throw new WorkOrderConflictException('Добавьте работу или товар перед закрытием заказа');
            }

            $order->close($actor, $this->taskService->getAcceptedTotalByWorkOrder($order) + ($products[$id] ?? 0));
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

    /**
     * @param list<int>|null $locationIds
     * @throws WorkOrderNotFoundException
     */
    public function getOpenById(int $id, ?array $locationIds): WorkOrder
    {
        return $this->repository->findOpenById($id, $locationIds) ?? throw new WorkOrderNotFoundException();
    }

    public function hasOrdersByUser(User $user): bool
    {
        return $this->repository->hasOrdersByUser($user);
    }

    /** @return list<WorkOrder> */
    public function getOpenByUser(User $user): array
    {
        return $this->repository->findOpenByUser($user);
    }

    public function getClientObject(WorkOrder $order): ?WorkObject
    {
        $object = $order->getWorkObject();

        return $object?->getClient()->getId() === $order->getClient()?->getId() ? $object : null;
    }

    public function getPageByUser(
        User $user,
        int $page,
        WorkOrderFilterDto $filters,
        ?WorkObject $object = null,
    ): WindowPage {
        return $this->repository->findPageByUser($user, $page, $filters, $object);
    }

    public function hasUnfinishedAtLocation(Location $location): bool
    {
        return $this->repository->hasUnfinishedAtLocation($location);
    }

    /**
     * @param list<Task> $tasks
     * @return array{
     *     completed: int,
     *     total: int,
     *     estimatedPrice: int,
     *     acceptedPrice: int,
     *     estimatedTotal: int,
     *     productTotal: int,
     *     counts: array<string, int>
     * }
     */
    public function getWorkSummary(array $tasks, int $productTotal): array
    {
        $counts = [];
        $completed = 0;
        $total = 0;
        $estimatedPrice = 0;
        $acceptedPrice = 0;
        foreach ($tasks as $task) {
            if ($task->getStatus() === TaskStatus::CANCELLED) {
                continue;
            }

            $status = $task->getStatus()->value;
            $counts[$status] = ($counts[$status] ?? 0) + 1;
            ++$total;
            $estimatedPrice += $task->getClientPriceSnapshot() ?? 0;
            if ($task->getStatus() === TaskStatus::ACCEPTED) {
                ++$completed;
                $acceptedPrice += $task->getClientPriceSnapshot() ?? 0;
            }
        }

        return [
            'counts' => $counts,
            'completed' => $completed,
            'total' => $total,
            'estimatedPrice' => $estimatedPrice,
            'acceptedPrice' => $acceptedPrice,
            'estimatedTotal' => $estimatedPrice + $productTotal,
            'productTotal' => $productTotal,
        ];
    }

    public function getDetails(WorkOrder $order, bool $withEmployee = false): WorkOrderDetailsDto
    {
        $tasks = $this->taskService->getAllByWorkOrder($order, $withEmployee);
        $lines = $this->workOrderProductService->getGroupedByWorkOrder([$order])[$order->getId()] ?? [];

        return new WorkOrderDetailsDto(
            order: $order,
            tasks: $tasks,
            workOrderProducts: $lines,
            workSummary: $this->getWorkSummary($tasks, array_sum(array_column($lines, 'amount'))),
        );
    }

    public function getBoardOrders(int $locationId, int $limit): array
    {
        $totals = $this->repository->countForDashboard($locationId)[$locationId] ?? ['opened' => 0, 'unpaid' => 0];
        $orders = $totals['opened'] ? $this->repository->findOpenForBoard($locationId, $limit) : [];

        return [
            'orderCount' => $totals['opened'],
            'unpaidCount' => $totals['unpaid'],
            'openOrders' => $orders,
            'orderSummaries' => $this->getOpenSummaries($orders),
            'unpaidOrders' => $totals['unpaid'] ? $this->repository->findAwaitingPayment($locationId, $limit) : [],
        ];
    }

    public function countOpenAtLocation(Location|int $location): int
    {
        return $this->repository->count(['location' => $location, 'status' => WorkOrderStatus::OPEN]);
    }

    /**
     * @param list<int>|null $locationIds
     * @return list<WorkOrder>
     */
    public function getRecentBySubject(
        Client|WorkObject $subject,
        ?array $locationIds,
        bool $open,
        int $limit = 5,
    ): array {
        return $this->repository->findRecentBySubject($subject, $locationIds, $open, $limit);
    }

    /**
     * @param list<WorkOrder> $orders
     * @return array<int, array{
     *     state: string,
     *     action: string,
     *     section: string,
     *     estimated: int,
     *     total: int,
     *     completed: int
     * }>
     */
    public function getOpenSummaries(array $orders): array
    {
        $open = array_values(array_filter(
            $orders,
            static fn (WorkOrder $order): bool => $order->getStatus() === WorkOrderStatus::OPEN,
        ));
        $counts = $this->taskService->summarizeByWorkOrders($open);
        $ids = array_map(static fn (WorkOrder $order): int => $order->getId(), $open);
        $products = $this->workOrderProductService->getTotalsByWorkOrderIds($ids);
        $result = [];
        foreach ($ids as $id) {
            $summary = $counts[$id] ?? ['total' => 0, 'completed' => 0, 'counts' => []];
            $result[$id] = [
                ...WorkOrderDetailsDto::describeOpenOrder($summary, isset($products[$id])),
                'total' => $summary['total'],
                'completed' => $summary['completed'],
                'estimated' => ($counts[$id]['estimated'] ?? 0) + ($products[$id] ?? 0),
            ];
        }

        return $result;
    }
}
