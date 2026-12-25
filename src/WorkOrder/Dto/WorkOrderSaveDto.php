<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\WorkOrder\Entity\WorkOrder;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\When;

final class WorkOrderSaveDto
{
    public array $visitInfo = [];

    #[NotNull(message: 'Выберите точку')]
    public ?int $locationId = null;
    public ?string $locationName = null;

    #[When(
        expression: 'this.workObjectId != null',
        constraints: [new NotNull(message: 'Выберите владельца объекта')],
    )]
    public ?int $clientId = null;
    public ?string $clientName = null;

    public ?int $workObjectId = null;
    public ?string $workObjectLabel = null;

    public static function fromWorkOrder(WorkOrder $workOrder): self
    {
        $dto = new self();
        $dto->visitInfo = $workOrder->getVisitInfo();
        $dto->locationId = $workOrder->getLocation()->getId();
        $dto->locationName = $workOrder->getLocation()->getName();
        $dto->clientId = $workOrder->getClient()?->getId();
        $dto->clientName = $workOrder->getClient()?->getUser()->getFullName();
        $object = $workOrder->getWorkObject();
        if ($object !== null) {
            $dto->workObjectId = $object->getId();
            $dto->workObjectLabel = $object->getIdentifier() ?? '№ ' . $object->getId();
        }

        return $dto;
    }
}
