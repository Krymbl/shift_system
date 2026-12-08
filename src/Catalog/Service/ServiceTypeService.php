<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceTypeSaveDto;
use App\Catalog\Entity\ServiceChecklistItem;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceType\ServiceChecklistConflictException;
use App\Catalog\Exception\ServiceType\ServiceTypeAlreadyArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeHasRelatedDataException;
use App\Catalog\Exception\ServiceType\ServiceTypeNameAlreadyTakenException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Repository\ServiceChecklistItemRepository;
use App\Catalog\Repository\ServiceTypeRepository;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Service\PositionService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ServiceTypeService
{
    private const array UNIQUE_EXCEPTIONS = [
        'service_type_name_lower_uniq' => ServiceTypeNameAlreadyTakenException::class,
    ];

    public function __construct(
        private ServiceTypeRepository $repository,
        private ServiceChecklistItemRepository $itemRepository,
        private PositionService $positionService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ServiceChecklistConflictException
     * @throws ServiceTypeNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     * @throws PositionArchivedException
     */
    public function create(ServiceTypeSaveDto $dto): ServiceType
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): ServiceType {
                if ($dto->requiredPosition !== null) {
                    $position = $this->positionService->getById(
                        $dto->requiredPosition->getId(),
                        LockMode::PESSIMISTIC_WRITE
                    );
                    $this->positionService->ensureActive($position);
                } else {
                    $position = null;
                }

                $serviceType = $dto->internal
                    ? ServiceType::internal(
                        $dto->name,
                        $dto->durationMinutes,
                        $dto->employeePay,
                        $dto->description,
                        $position
                    )
                    : ServiceType::billable(
                        $dto->name,
                        $dto->durationMinutes,
                        $dto->employeePay,
                        $dto->clientPrice,
                        $dto->description,
                        $position
                    );

                $this->repository->save($serviceType, false);

                foreach ($dto->checklistItems as $checklistItem) {
                    if ($checklistItem->id !== null) {
                        throw new ServiceChecklistConflictException();
                    }

                    $item = new ServiceChecklistItem($checklistItem->position, $checklistItem->text, $serviceType);
                    $serviceType->getServiceChecklistItems()->add($item);
                    $this->itemRepository->save($item, flush: false);
                }

                return $serviceType;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws ServiceChecklistConflictException
     * @throws ServiceTypeNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     * @throws PositionArchivedException
     */
    public function update(ServiceType $serviceType, ServiceTypeSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($serviceType, $dto): void {
                $serviceType = $this->getById($serviceType->getId(), false, lockMode: LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotArchived($serviceType);

                $this->updateChecklist($serviceType, $dto);

                $serviceType->setName($dto->name);
                $serviceType->setDescription($dto->description);
                $serviceType->setDurationMinutes($dto->durationMinutes);
                $serviceType->setEmployeePay($dto->employeePay);

                if ($dto->requiredPosition !== $serviceType->getRequiredPosition()) {
                    $position = $dto->requiredPosition;
                    if ($position !== null) {
                        $position = $this->positionService->getById($position->getId(), LockMode::PESSIMISTIC_WRITE);
                        $this->positionService->ensureActive($position);
                    }

                    $serviceType->setRequiredPosition($position);
                }

                if ($dto->internal) {
                    $serviceType->makeInternal();
                } else {
                    $serviceType->makeBillable($dto->clientPrice);
                }
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws ServiceChecklistConflictException
     */
    private function updateChecklist(ServiceType $serviceType, ServiceTypeSaveDto $dto): void
    {
        $remaining = [];
        foreach ($serviceType->getServiceChecklistItems() as $item) {
            $remaining[$item->getId()] = $item;
        }

        foreach ($dto->checklistItems as $row) {
            if ($row->id === null) {
                $item = new ServiceChecklistItem($row->position, $row->text, $serviceType);
                $serviceType->getServiceChecklistItems()->add($item);
                $this->itemRepository->save($item, flush: false);
                continue;
            }

            $item = $remaining[$row->id] ?? throw new ServiceChecklistConflictException();
            unset($remaining[$row->id]);
            $item->setPosition($row->position);
            $item->setText($row->text);
        }

        foreach ($remaining as $item) {
            $serviceType->getServiceChecklistItems()->removeElement($item);
            $this->itemRepository->remove($item, flush: false);
        }
    }

    /**
     * @throws ServiceTypeHasRelatedDataException
     * @throws ServiceTypeNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $serviceType = $this->getById($id, false, LockMode::PESSIMISTIC_WRITE);
                $this->repository->remove($serviceType, flush: false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new ServiceTypeHasRelatedDataException($e);
        }
    }

    /**
     * @throws ServiceTypeAlreadyArchivedException
     * @throws ServiceTypeNotFoundException
     */
    public function archive(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $serviceType = $this->getById($id, false, LockMode::PESSIMISTIC_WRITE);

            if ($serviceType->isArchived()) {
                throw new ServiceTypeAlreadyArchivedException();
            }

            $serviceType->setArchivedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws ServiceTypeNotArchivedException
     * @throws ServiceTypeNotFoundException
     * todo как-то првоерять, что должность неархивированная. А если архивированная, давать доступ скинуть джолжность.
     */
    public function reinstate(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $serviceType = $this->getById($id, false, lockMode: LockMode::PESSIMISTIC_WRITE);

            if (!$serviceType->isArchived()) {
                throw new ServiceTypeNotArchivedException();
            }

            $serviceType->setArchivedAt(null);
        });
    }

    /**
     * @throws ServiceTypeNotFoundException
     */
    public function getById(int $id, bool $withChecklistItems = true, ?LockMode $lockMode = null): ServiceType
    {
        $serviceType = $withChecklistItems
            ? $this->repository->findByIdWithChecklistItems($id, $lockMode)
            : $this->repository->find($id, $lockMode);

        if ($serviceType === null) {
            throw new ServiceTypeNotFoundException();
        }

        return $serviceType;
    }

    /** @return list<ServiceType> */
    public function getAll(bool $withChecklistItems = true): array
    {
        return $withChecklistItems
            ? $this->repository->findAllWithChecklistItems()
            : $this->repository->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    private function mapUniqueViolation(UniqueConstraintViolationException $e): ServiceTypeNameAlreadyTakenException
    {
        /**
         * @var class-string<ServiceTypeNameAlreadyTakenException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }

    /**
     * @throws ServiceTypeArchivedException
     */
    public function ensureNotArchived(ServiceType $serviceType): void
    {
        if ($serviceType->isArchived()) {
            throw new ServiceTypeArchivedException();
        }
    }
}
