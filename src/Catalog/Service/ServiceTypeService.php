<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\ServiceTypeSaveDto;
use App\Catalog\Entity\ServiceType;
use App\Catalog\Exception\ServiceType\ServiceTypeAlreadyArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNameAlreadyTakenException;
use App\Catalog\Exception\ServiceType\ServiceTypeHasRelatedDataException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Repository\ServiceTypeRepository;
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
        private ServiceChecklistItemService $serviceChecklistItemService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ServiceTypeNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function create(ServiceTypeSaveDto $dto): ServiceType
    {
        try {
            // TODO: Проверить состояние выбранной должности с учётом параллельной архивации.
            return $this->entityManager->wrapInTransaction(function () use ($dto): ServiceType
            {
                $serviceType = $dto->internal
                    ? ServiceType::internal(
                        $dto->name,
                        $dto->durationMinutes,
                        $dto->employeePay,
                        $dto->description,
                        $dto->requiredPosition
                    )
                    : ServiceType::billable(
                        $dto->name,
                        $dto->durationMinutes,
                        $dto->employeePay,
                        $dto->clientPrice,
                        $dto->description,
                        $dto->requiredPosition
                    );

                $this->repository->save($serviceType, false);

                foreach ($dto->checklistItems as $checklistItem) {
                    $this->serviceChecklistItemService->create($checklistItem, false);
                }

                return $serviceType;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws ServiceTypeNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     */
    public function update(ServiceType $serviceType, ServiceTypeSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($serviceType, $dto): void {
                $serviceType = $this->getById($serviceType->getId(), false, lockMode: LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotArchived($serviceType);

                // TODO: Согласовать изменение услуги с архивацией выбранной должности.
                $serviceType->setName($dto->name);
                $serviceType->setDescription($dto->description);
                $serviceType->setDurationMinutes($dto->durationMinutes);
                $serviceType->setEmployeePay($dto->employeePay);
                $serviceType->setRequiredPosition($dto->requiredPosition);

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
