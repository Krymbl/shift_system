<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Organization\Dto\Filter\LocationFilterDto;
use App\Organization\Dto\LocationSaveDto;
use App\Organization\Entity\Location;
use App\Organization\Exception\Department\DepartmentClosureException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\Location\LocationAlreadyClosedException;
use App\Organization\Exception\Location\LocationAlreadyOpenException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationHasRelatedDataException;
use App\Organization\Exception\Location\LocationHasUnfinishedWorkException;
use App\Organization\Exception\Location\LocationNameAlreadyTakenException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Repository\LocationRepository;
use App\Task\Service\TaskService;
use App\WorkOrder\Service\WorkOrderService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class LocationService
{
    private const array UNIQUE_EXCEPTIONS = [
        'location_name_lower_uniq' => LocationNameAlreadyTakenException::class,
    ];

    public function __construct(
        #[Autowire(lazy: true)]
        private DepartmentService $departmentService,
        #[Autowire(lazy: true)]
        private TaskService $taskService,
        #[Autowire(lazy: true)]
        private WorkOrderService $workOrderService,
        private LocationRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @throws LocationNameAlreadyTakenException */
    public function create(LocationSaveDto $dto): Location
    {
        try {
            $location = new Location(
                name: $dto->name,
                address: $dto->address,
                phone: $dto->phone,
            );

            $this->repository->save($location);

            return $location;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws LocationClosedException
     * @throws LocationNameAlreadyTakenException
     * @throws LocationNotFoundException
     */
    public function update(int $id, LocationSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $dto): void {
                $location = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
                $this->ensureOpen($location);

                $location->setName($dto->name);
                $location->setAddress($dto->address);
                $location->setPhone($dto->phone);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws LocationHasRelatedDataException
     * @throws LocationNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->repository->remove($this->getById($id));
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new LocationHasRelatedDataException($e);
        }
    }

    /**
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosureException
     * @throws LocationHasUnfinishedWorkException
     * @throws LocationAlreadyClosedException
     * @throws LocationNotFoundException
     */
    public function close(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $closedAt = new \DateTimeImmutable('today');
            $location = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if ($location->isClosed()) {
                throw new LocationAlreadyClosedException();
            }

            if (
                $this->workOrderService->hasUnfinishedAtLocation($location)
                || $this->taskService->hasUnfinishedAtLocation($location)
            ) {
                throw new LocationHasUnfinishedWorkException('На точке остались незавершённые задачи или заказы');
            }
            $this->departmentService->closeForLocation($location, $closedAt, $actor);
            $location->setClosedAt($closedAt);
        });
    }

    /**
     * @throws LocationAlreadyOpenException
     * @throws LocationNotFoundException
     */
    public function reopen(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $location = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$location->isClosed()) {
                throw new LocationAlreadyOpenException();
            }

            $location->setClosedAt(null);
        });
    }

    /**
     * @throws LocationNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): Location
    {
        return $this->repository->find($id, $lockMode) ?? throw new LocationNotFoundException();
    }

    /**
     * @param list<int>|null $locationIds
     * @return array<int, string>
     */
    public function getOpenNamesByLocationIds(?array $locationIds): array
    {
        return $this->repository->findOpenNamesByLocationIds($locationIds);
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(?array $locationIds, int $page, LocationFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByLocationIds($locationIds, $page, $filters);
    }

    /**
     * @throws LocationClosedException
     */
    public function ensureOpen(Location $location): void
    {
        if ($location->isClosed()) {
            throw new LocationClosedException();
        }
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): LocationNameAlreadyTakenException {
        /** @var LocationNameAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
