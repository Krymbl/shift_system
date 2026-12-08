<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceChecklistItemSaveDto;
use App\Catalog\Entity\ServiceChecklistItem;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceChecklistItem\ServiceChecklistItemNotFoundException;
use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Repository\ServiceChecklistItemRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ServiceChecklistItemService
{
    public function __construct(
        private ServiceChecklistItemRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function create(ServiceType $serviceType, ServiceChecklistItemSaveDto $dto): ServiceChecklistItem
    {
        $item = new ServiceChecklistItem(
            $dto->position,
            $dto->text,
            $serviceType,
        );
        $this->repository->save($item, flush: false);

        return $item;
    }

    public function update(ServiceChecklistItem $item, ServiceChecklistItemSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($item, $dto): void {
            $item = $this->getById($item->getId(), LockMode::PESSIMISTIC_WRITE);
            $item->setPosition($dto->position);
            $item->setText($dto->text);
        });
    }

    /**
     * @throws ServiceChecklistItemNotFoundException
     */
    public function delete(int $id): void
    {
        $item = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
        $this->repository->remove($item, flush: false);
    }

    /** @throws ServiceChecklistItemNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null): ServiceChecklistItem
    {
        return $this->repository->find($id, $lockMode) ?? throw new ServiceChecklistItemNotFoundException();
    }
}
