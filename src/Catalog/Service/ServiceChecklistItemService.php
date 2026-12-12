<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceChecklistItemSaveDto;
use App\Catalog\Entity\ServiceChecklistItem;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Repository\ServiceChecklistItemRepository;

final readonly class ServiceChecklistItemService
{
    public function __construct(
        private ServiceChecklistItemRepository $repository,
    ) {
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
