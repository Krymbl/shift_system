<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceChecklistItemSaveDto;
use App\Catalog\Entity\ServiceChecklistItem;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceChecklistItem\ServiceChecklistItemHasRelatedDataException;
use App\Catalog\Exception\ServiceChecklistItem\ServiceChecklistItemNotFoundException;
use App\Catalog\Repository\ServiceChecklistItemRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ServiceChecklistItemService
{
    public function __construct(
        private ServiceChecklistItemRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function create(ServiceChecklistItemSaveDto $dto, bool $flush = true): ServiceChecklistItem
    {
        // TODO проверить порядок пунктов услуги.
        $item = new ServiceChecklistItem(
            $dto->position,
            $dto->text,
            $dto->serviceType,
        );

        $this->repository->save($item, $flush);

        return $item;
    }

    public function update(ServiceChecklistItem $item, ServiceChecklistItemSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($item, $dto): void {
            // TODO: Обновление: проверить порядок пунктов услуги.
            throw new \LogicException('TODO');
        });
    }

    /**
     * @throws ServiceChecklistItemNotFoundException
     * @throws ServiceChecklistItemHasRelatedDataException
     */
    public function delete(int $id): void
    {
        // TODO: Проверки перед удалением.
        try {
            $this->repository->remove($this->getById($id));
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new ServiceChecklistItemHasRelatedDataException($e);
        }
    }

    /** @throws ServiceChecklistItemNotFoundException */
    public function getById(int $id): ServiceChecklistItem
    {
        return $this->repository->find($id) ?? throw new ServiceChecklistItemNotFoundException();
    }

    /** @return list<ServiceChecklistItem> */
    public function getAllByServiceType(ServiceType $serviceType): array
    {
        return $this->repository->findBy(['service_type' => $serviceType]);
    }
}
