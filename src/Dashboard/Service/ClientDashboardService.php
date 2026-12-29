<?php

declare(strict_types=1);

namespace App\Dashboard\Service;

use App\Identity\Entity\User;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\Task\Service\TaskService;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Service\WorkObjectService;
use App\WorkOrder\Service\WorkOrderProductService;
use App\WorkOrder\Service\WorkOrderService;

final readonly class ClientDashboardService
{
    public function __construct(
        private WorkObjectService $workObjectService,
        private WorkOrderService $workOrderService,
        private WorkOrderProductService $productService,
        private TaskService $taskService,
    ) {
    }

    public function getData(User $user): array
    {
        $orders = $this->workOrderService->getOpenByUser($user);
        $tasks = $this->taskService->getGroupedByWorkOrder($orders);
        $products = $this->productService->getGroupedByWorkOrder($orders);
        $summaries = [];
        foreach ($orders as $order) {
            $id = $order->getId();
            $works = array_reverse($tasks[$id] ?? []);
            $lines = array_reverse($products[$id] ?? []);
            $summaries[$id] = [
                'tasks' => array_filter(
                    $works,
                    static fn (Task $task): bool => $task->getStatus() !== TaskStatus::CANCELLED,
                ),
                'products' => $lines,
                'progress' => $this->workOrderService->getWorkSummary(
                    $works,
                    array_sum(array_column($lines, 'amount')),
                ),
            ];
        }

        $objects = $this->groupByObject($user, $orders);

        return [
            ...$objects,
            'empty' => !$objects['objects'] && !$orders && !$this->workOrderService->hasOrdersByUser($user),
            'summaries' => $summaries,
        ];
    }

    public function getObjects(User $user): array
    {
        return $this->groupByObject($user, $this->workOrderService->getOpenByUser($user));
    }

    /** @param list<WorkOrder> $orders */
    private function groupByObject(User $user, array $orders): array
    {
        $byObject = [];
        $objects = [];
        $withoutObject = [];
        foreach ($orders as $order) {
            $object = $this->workOrderService->getClientObject($order);
            if ($object === null) {
                $withoutObject[] = $order;
                continue;
            }

            $objects[$object->getId()] = $object;
            $byObject[$object->getId()][] = $order;
        }

        foreach ($this->workObjectService->getActiveByUser($user) as $object) {
            $objects[$object->getId()] = $object;
        }

        return [
            'objects' => $objects,
            'ordersByObject' => $byObject,
            'withoutObject' => $withoutObject,
        ];
    }
}
