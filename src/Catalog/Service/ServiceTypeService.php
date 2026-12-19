<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceTypeSaveDto;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceType\ServiceChecklistConflictException;
use App\Catalog\Exception\ServiceType\ServiceTypeAlreadyArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeHasRelatedDataException;
use App\Catalog\Exception\ServiceType\ServiceTypeNameAlreadyTakenException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Repository\ServiceTypeRepository;
use App\Common\Util\UniqueViolationMapper;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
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
        private ServiceChecklistItemService $checklistService,
        private PositionService $positionService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     * @throws ServiceTypeNameAlreadyTakenException
     */
    public function create(ServiceTypeSaveDto $dto): ServiceType
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): ServiceType {
                $position = $dto->requiredPosition;
                if ($position !== null) {
                    $position = $this->positionService->getById($position->getId(), LockMode::PESSIMISTIC_READ);
                    $this->positionService->ensureActive($position);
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

                $positionNumber = 1;
                foreach ($dto->getChecklistItemsInPositionOrder() as $checklistItem) {
                    $this->checklistService->create($serviceType, $checklistItem, $positionNumber++);
                }

                return $serviceType;
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     * @throws ServiceChecklistConflictException
     * @throws ServiceTypeArchivedException
     * @throws ServiceTypeNameAlreadyTakenException
     * @throws ServiceTypeNotFoundException
     */
    public function update(ServiceType $serviceType, ServiceTypeSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($serviceType, $dto): void {
                $serviceType = $this->getById($serviceType->getId(), lockMode: LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotArchived($serviceType);

                $position = $dto->requiredPosition;
                if ($position !== null) {
                    $position = $this->positionService->getById($position->getId(), LockMode::PESSIMISTIC_READ);
                    $this->positionService->ensureActive($position);
                }

                $this->updateChecklist($serviceType, $dto);

                $serviceType->setName($dto->name);
                $serviceType->setDescription($dto->description);
                $serviceType->setDurationMinutes($dto->durationMinutes);
                $serviceType->setEmployeePay($dto->employeePay);

                $serviceType->setRequiredPosition($position);

                if ($dto->internal) {
                    $serviceType->makeInternal();
                } else {
                    $serviceType->makeBillable($dto->clientPrice);
                }
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (UniqueConstraintViolationException $e) {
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

        $positionNumber = 1;
        foreach ($dto->getChecklistItemsInPositionOrder() as $itemDto) {
            if ($itemDto->id === null) {
                $this->checklistService->create($serviceType, $itemDto, $positionNumber++);
                continue;
            }

            $item = $remaining[$itemDto->id] ?? throw new ServiceChecklistConflictException();
            unset($remaining[$itemDto->id]);

            $this->checklistService->update($item, $itemDto, $positionNumber++);
        }

        foreach ($dto->removedChecklistItemIds as $id) {
            $item = $remaining[$id] ?? throw new ServiceChecklistConflictException();
            unset($remaining[$id]);
            $this->checklistService->delete($item);
        }

        if ($remaining !== []) {
            throw new ServiceChecklistConflictException();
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
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (ForeignKeyConstraintViolationException $e) {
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
     * @throws PositionArchivedException
     * @throws ServiceTypeNotArchivedException
     * @throws ServiceTypeNotFoundException
     */
    public function reinstate(int $id, ?int $removeArchivedPositionId = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $removeArchivedPositionId): void {
            $serviceType = $this->getById($id, false, lockMode: LockMode::PESSIMISTIC_WRITE);

            if (!$serviceType->isArchived()) {
                throw new ServiceTypeNotArchivedException();
            }

            $position = $serviceType->getRequiredPosition();
            if ($position !== null) {
                $position = $this->positionService->getById($position->getId(), LockMode::PESSIMISTIC_READ);
                if ($position->isArchived() && $position->getId() === $removeArchivedPositionId) {
                    $serviceType->setRequiredPosition(null);
                } else {
                    $this->positionService->ensureActive($position);
                }
            }

            $serviceType->setArchivedAt(null);
        });
    }

    /**
     * @throws ServiceTypeNotFoundException
     */
    public function getById(int $id, bool $withChecklistItems = true, ?LockMode $lockMode = null): ServiceType
    {
        if (!$withChecklistItems || $lockMode !== null) {
            $serviceType = $this->repository->find($id, $lockMode) ?? throw new ServiceTypeNotFoundException();
            if (!$withChecklistItems) {
                return $serviceType;
            }
        }

        return $this->repository->findByIdWithRelations($id) ?? throw new ServiceTypeNotFoundException();
    }

    /** @return list<ServiceType> */
    public function getAll(bool $withChecklistItems = true): array
    {
        return $withChecklistItems
            ? $this->repository->findAllWithChecklistItems()
            : $this->repository->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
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

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): ServiceTypeNameAlreadyTakenException {
        /** @var ServiceTypeNameAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
