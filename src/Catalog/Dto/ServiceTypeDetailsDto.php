<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\ServiceType;

final class ServiceTypeDetailsDto
{
    public string $name;
    public ?string $description;
    public int $durationMinutes;
    public int $employeePay;
    public ?int $clientPrice;
    public ?int $requiredPositionId;
    public ?string $requiredPositionName;
    public bool $positionArchived;

    /** @var list<string> */
    public array $items = [];

    public static function fromServiceType(ServiceType $serviceType): self
    {
        $dto = new self();
        $position = $serviceType->getRequiredPosition();

        $dto->name = $serviceType->getName();
        $dto->description = $serviceType->getDescription();
        $dto->durationMinutes = $serviceType->getDurationMinutes();
        $dto->employeePay = $serviceType->getEmployeePay();
        $dto->clientPrice = $serviceType->getClientPrice();
        $dto->requiredPositionId = $position?->getId();
        $dto->requiredPositionName = $position?->getName();
        $dto->positionArchived = $position?->isArchived() ?? false;

        foreach ($serviceType->getServiceChecklistItems() as $item) {
            $dto->items[] = $item->getText();
        }

        return $dto;
    }
}
