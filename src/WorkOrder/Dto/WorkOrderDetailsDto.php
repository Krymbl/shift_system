<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Entity\WorkOrderProduct;
use App\WorkOrder\Enum\WorkOrderStatus;

final readonly class WorkOrderDetailsDto
{
    /**
     * @param list<Task> $tasks
     * @param list<array{line: WorkOrderProduct, amount: int}> $workOrderProducts
     * @param array{
     *     completed: int,
     *     total: int,
     *     estimatedPrice: int,
     *     acceptedPrice: int,
     *     estimatedTotal: int,
     *     productTotal: int,
     *     counts: array<string, int>
     * } $workSummary
     */
    public function __construct(
        public WorkOrder $order,
        public array $tasks,
        public array $workOrderProducts,
        public array $workSummary,
    ) {
    }

    /** @return list<string> */
    public function getStatusActions(): array
    {
        if ($this->order->getStatus() !== WorkOrderStatus::OPEN) {
            return [];
        }

        return self::openOrderActions(
            $this->workSummary['total'],
            $this->workSummary['completed'],
            $this->workOrderProducts !== [],
        );
    }

    /** @return array{state: string, action: string, section: string} */
    public function getOpenState(): array
    {
        return self::describeOpenOrder($this->workSummary, $this->workOrderProducts !== []);
    }

    /**
     * @param array{total: int, completed: int, counts: array<string, int>} $summary
     * @return array{state: string, action: string, section: string}
     */
    public static function describeOpenOrder(array $summary, bool $hasProducts): array
    {
        $actions = self::openOrderActions($summary['total'], $summary['completed'], $hasProducts);
        if (in_array('close', $actions, true)) {
            return ['state' => 'Готов к закрытию', 'action' => 'Перейти к закрытию', 'section' => 'completion'];
        }
        if (!$summary['total']) {
            return ['state' => 'Нет работ и товаров', 'action' => 'Добавить позиции', 'section' => 'tasks'];
        }

        $counts = $summary['counts'];
        $labels = [];
        $statusLabels = [
            TaskStatus::SUBMITTED->value => 'На проверке',
            TaskStatus::NEW->value => 'Требуется назначение',
            TaskStatus::IN_PROGRESS->value => 'В работе',
            TaskStatus::ASSIGNED->value => 'Назначено',
        ];
        foreach ($statusLabels as $status => $label) {
            if (!empty($counts[$status])) {
                $labels[] = $label . ': ' . $counts[$status];
            }
        }

        $action = match (true) {
            !empty($counts[TaskStatus::SUBMITTED->value]) => 'Проверить работы',
            !empty($counts[TaskStatus::NEW->value]) => 'Распределить задачи',
            default => 'Открыть заказ',
        };

        return ['state' => implode(' · ', $labels), 'action' => $action, 'section' => 'tasks'];
    }

    /** @return list<string> */
    private static function openOrderActions(int $total, int $completed, bool $hasProducts): array
    {
        if ($total === 0) {
            return $hasProducts ? ['close', 'cancel'] : ['cancel'];
        }

        return $completed === $total ? ['close'] : [];
    }
}
