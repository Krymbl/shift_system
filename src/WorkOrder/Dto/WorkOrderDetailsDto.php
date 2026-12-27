<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\Task\Entity\Task;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Entity\WorkOrderProduct;

final readonly class WorkOrderDetailsDto
{
    /**
     * @param list<Task> $tasks
     * @param list<WorkOrderProduct> $workOrderProducts
     */
    public function __construct(
        public WorkOrder $order,
        public array $tasks,
        public array $workOrderProducts,
        public ?int $total,
    ) {
    }
}
