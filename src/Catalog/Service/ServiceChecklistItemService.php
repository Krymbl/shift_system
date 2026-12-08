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
        private ServiceTypeService $serviceTypeService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function create(int $serviceTypeId, ServiceChecklistItemSaveDto $dto): ServiceChecklistItem
    {
        return $this->entityManager->wrapInTransaction(function () use ($serviceTypeId, $dto): ServiceChecklistItem {
            $serviceType = $this->getEditableServiceType($serviceTypeId);
            // TODO проверить порядок пунктов услуги.
            $item = new ServiceChecklistItem(
                $dto->position,
                $dto->text,
                $serviceType,
            );
            // TODO (приоритет): согласовать вставку и перенумерацию пунктов под блокировкой услуги.
            $this->repository->save($item, flush: false);

            return $item;
        });
    }

    public function update(ServiceChecklistItem $item, ServiceChecklistItemSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($item, $dto): void {
            $this->getEditableServiceType($item->getServiceType()->getId());
            $item = $this->getById($item->getId(), LockMode::PESSIMISTIC_WRITE);
            $item->setPosition($dto->position);
            $item->setText($dto->text);
        });
    }

    public function delete(int $id): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($id): int {
            $serviceTypeId = $this->getById($id)->getServiceType()->getId();
            $this->getEditableServiceType($serviceTypeId);
            $item = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            // TODO (приоритет): после удаления перенумеровать оставшиеся позиции под той же блокировкой.
            $this->repository->remove($item, flush: false);

            return $serviceTypeId;
        });
    }

    /**
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     */
    private function getEditableServiceType(int $id): ServiceType
    {
        $serviceType = $this->serviceTypeService->getById($id, withChecklistItems: false, lockMode: LockMode::PESSIMISTIC_WRITE);
        $this->serviceTypeService->ensureNotArchived($serviceType);

        return $serviceType;
    }

    /** @throws ServiceChecklistItemNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null): ServiceChecklistItem
    {
        return $this->repository->find($id, $lockMode) ?? throw new ServiceChecklistItemNotFoundException();
    }
}
