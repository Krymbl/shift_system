<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\Task\Entity\Task;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Entity\WorkOrderProduct;

final readonly class WorkOrderDetailsDto
{
    public WorkOrder $order;

    /** @var list<Task> $tasks  */
    public array $tasks;

    /** @var list<WorkOrderProduct> $workOrderProducts */
    public array $workOrderProducts;

    public ?int $total;

    /**
     * @param list<Task> $tasks
     * @param list<WorkOrderProduct> $workOrderProducts
     */
    public function __construct(
        WorkOrder $order,
        array $tasks,
        array $workOrderProducts,
        ?int $total,
    ) {
        $this->order = $order;
        $this->tasks = $tasks;
        $this->workOrderProducts = $workOrderProducts;
        $this->total = $total;
    }
}
