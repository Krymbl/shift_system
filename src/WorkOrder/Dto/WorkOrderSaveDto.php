<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\Task\Dto\TaskSaveDto;
use App\WorkOrder\Entity\WorkOrder;
use Symfony\Component\Validator\Constraints as Assert;

use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class WorkOrderSaveDto
{
    public array $visitInfo = [];

    #[Assert\NotNull(message: 'Выберите точку')]
    public ?int $locationId = null;
    public ?string $locationName = null;

    #[Assert\When(
        expression: 'this.workObjectId != null',
        constraints: [new Assert\NotNull(message: 'Выберите владельца объекта')],
    )]
    public ?int $clientId = null;
    public ?string $clientName = null;

    public ?int $workObjectId = null;
    public ?string $workObjectLabel = null;

    /** @var array<int, TaskSaveDto> */
    #[Assert\Valid]
    public array $tasks = [];

    /** @var array<int, WorkOrderProductSaveDto> */
    #[Assert\Valid]
    public array $products = [];

    #[Assert\Callback(groups: ['order'])]
    public function validateContents(ExecutionContextInterface $context): void
    {
        if ($this->tasks === [] && $this->products === []) {
            $context->addViolation('Добавьте хотя бы одну работу или товар');
        }

        $seen = [];
        foreach ($this->products as $index => $line) {
            if ($line->productId === null) {
                continue;
            }
            if (isset($seen[$line->productId])) {
                $context->buildViolation('Товар уже добавлен. Измените количество в первой строке этого товара.')
                    ->atPath("products[$index].productId")
                    ->addViolation();
            }
            $seen[$line->productId] = true;
        }
    }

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
