<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Catalog\Dto\Filter\ServiceTypeFilterDto;
use App\Catalog\Dto\ServiceTypeDetailsDto;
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
use App\Identity\Entity\User;
use App\Organization\Entity\Position;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Service\PositionService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Psr\Log\LoggerInterface;

final readonly class ServiceTypeService
{
    private const array UNIQUE_EXCEPTIONS = [
        'service_type_name_lower_uniq' => ServiceTypeNameAlreadyTakenException::class,
    ];

    public function __construct(
        private ServiceTypeRepository $repository,
        private ServiceChecklistItemService $serviceChecklistItemService,
        private PositionService $positionService,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     * @throws ServiceTypeNameAlreadyTakenException
     */
    public function create(ServiceTypeSaveDto $dto, User $actor): ServiceType
    {
        try {
            $serviceType = $this->entityManager->wrapInTransaction(function () use ($dto): ServiceType {
                $position = $this->loadRequiredPosition($dto->requiredPositionId);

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

                $this->serviceChecklistItemService->createAll($serviceType, $dto->checklistItems);

                return $serviceType;
            });

            $this->logEmployeePay($actor, $serviceType->getId(), $serviceType->getEmployeePay());

            return $serviceType;
        } catch (UniqueConstraintViolationException $e) {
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
    public function update(int $id, ServiceTypeSaveDto $dto, User $actor): void
    {
        try {
            $previousPay = $this->entityManager->wrapInTransaction(function () use ($id, $dto): int {
                $serviceType = $this->getById($id, LockMode::PESSIMISTIC_WRITE, withChecklistItems: true);
                $this->ensureNotArchived($serviceType);

                $position = $this->loadRequiredPosition($dto->requiredPositionId);

                $this->serviceChecklistItemService->synchronize(
                    $serviceType,
                    $dto->checklistItems,
                    $dto->removedChecklistItemIds,
                );

                $serviceType->setName($dto->name);
                $serviceType->setDescription($dto->description);
                $serviceType->setDurationMinutes($dto->durationMinutes);
                $previousPay = $serviceType->getEmployeePay();
                $serviceType->setEmployeePay($dto->employeePay);

                $serviceType->setRequiredPosition($position);

                if ($dto->internal) {
                    $serviceType->makeInternal();
                } else {
                    $serviceType->makeBillable($dto->clientPrice);
                }

                return $previousPay;
            });

            if ($previousPay !== $dto->employeePay) {
                $this->logEmployeePay($actor, $id, $dto->employeePay, $previousPay);
            }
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
                $serviceType = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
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
            $serviceType = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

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
            $serviceType = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$serviceType->isArchived()) {
                throw new ServiceTypeNotArchivedException();
            }

            $position = $serviceType->getRequiredPosition();
            if ($position !== null) {
                $position = $this->positionService->getById($position->getId(), LockMode::PESSIMISTIC_READ);
                if ($position->isArchived() && $position->getId() === $removeArchivedPositionId) {
                    $serviceType->setRequiredPosition(null);
                } else {
                    $this->positionService->ensureNotArchived($position);
                }
            }

            $serviceType->setArchivedAt(null);
        });
    }

    /**
     * @throws ServiceTypeNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withChecklistItems = false): ServiceType
    {
        if (!$withChecklistItems) {
            return $this->repository->find($id, $lockMode) ?? throw new ServiceTypeNotFoundException();
        }

        if ($lockMode !== null) {
            $this->repository->find($id, $lockMode) ?? throw new ServiceTypeNotFoundException();
        }

        return $this->repository->findByIdWithRelations($id) ?? throw new ServiceTypeNotFoundException();
    }

    /**
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     */
    public function getDetails(int $id): ServiceTypeDetailsDto
    {
        $serviceType = $this->getById($id, withChecklistItems: true);
        $this->ensureNotArchived($serviceType);

        return ServiceTypeDetailsDto::fromServiceType($serviceType);
    }

    public function getPage(int $page, ServiceTypeFilterDto $filters): WindowPage
    {
        return $this->repository->findPage($page, $filters);
    }

    /**
     * @param int[] $ids
     * @return array<int, ServiceType>
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     */
    public function getActiveByIdsForRead(array $ids): array
    {
        /** @var array<ServiceType $items */
        $items = $this->repository->findByIdsForRead($ids);
        foreach ($ids as $id) {
            $this->ensureNotArchived($items[$id] ?? throw new ServiceTypeNotFoundException());
        }

        return $items;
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

    /**
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     */
    private function loadRequiredPosition(?int $id): ?Position
    {
        if ($id === null) {
            return null;
        }

        $position = $this->positionService->getById($id, LockMode::PESSIMISTIC_READ);
        $this->positionService->ensureNotArchived($position);

        return $position;
    }

    private function logEmployeePay(User $actor, int $id, int $pay, ?int $previousPay = null): void
    {
        $this->auditLogger->info('Установлена оплата сотруднику за услугу', [
            'actorId' => $actor->getId(),
            'serviceTypeId' => $id,
            'previousPay' => $previousPay,
            'employeePay' => $pay,
        ]);
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): ServiceTypeNameAlreadyTakenException {
        /** @var ServiceTypeNameAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
