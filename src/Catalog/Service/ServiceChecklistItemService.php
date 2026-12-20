<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceChecklistItemSaveDto;
use App\Catalog\Entity\ServiceChecklistItem;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceType\ServiceChecklistConflictException;
use App\Catalog\Repository\ServiceChecklistItemRepository;
use App\Common\Trait\ChecklistSynchronizationTrait;

final readonly class ServiceChecklistItemService
{
    /** @use ChecklistSynchronizationTrait<ServiceType, ServiceChecklistItem, ServiceChecklistItemSaveDto> */
    use ChecklistSynchronizationTrait;

    public function __construct(
        private ServiceChecklistItemRepository $repository,
    ) {
    }

    /** @param list<ServiceChecklistItemSaveDto> $checklistItems */
    public function createAll(ServiceType $serviceType, array $checklistItems): void
    {
        $this->createChecklistItems($serviceType, $checklistItems);
    }

    /**
     * @param list<ServiceChecklistItemSaveDto> $checklistItems
     * @param list<string> $removedChecklistItemIds
     * @throws ServiceChecklistConflictException
     */
    public function synchronize(ServiceType $serviceType, array $checklistItems, array $removedChecklistItemIds): void
    {
        $this->synchronizeChecklistItems(
            $serviceType,
            $serviceType->getServiceChecklistItems(),
            $checklistItems,
            $removedChecklistItemIds,
            ServiceChecklistConflictException::class,
        );
    }

    public function create(ServiceType $serviceType, ServiceChecklistItemSaveDto $dto, int $position): ServiceChecklistItem
    {
        $item = new ServiceChecklistItem(
            $position,
            $dto->text,
            $serviceType,
        );
        $this->repository->save($item, flush: false);

        return $item;
    }

    public function update(ServiceChecklistItem $item, ServiceChecklistItemSaveDto $dto, int $position): void
    {
        $item->setPosition($position);
        $item->setText($dto->text);
    }

    public function delete(ServiceChecklistItem $item): void
    {
        $this->repository->remove($item, flush: false);
    }
}
