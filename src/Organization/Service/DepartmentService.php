<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Organization\Dto\DepartmentSaveDto;
use App\Organization\Dto\Filter\DepartmentFilterDto;
use App\Organization\Entity\Department;
use App\Organization\Entity\Location;
use App\Organization\Exception\Department\DepartmentAlreadyClosedException;
use App\Organization\Exception\Department\DepartmentAlreadyOpenException;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentClosureException;
use App\Organization\Exception\Department\DepartmentHasRelatedDataException;
use App\Organization\Exception\Department\DepartmentNameAlreadyTakenException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Repository\DepartmentRepository;
use App\Shift\Service\ShiftService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DepartmentService
{
    private const array UNIQUE_EXCEPTIONS = [
        'department_location_name_active_uniq' => DepartmentNameAlreadyTakenException::class,
    ];

    public function __construct(
        #[Autowire(lazy: true)]
        private EmployeeAssignmentService $employeeAssignmentService,
        #[Autowire(lazy: true)]
        private ShiftService $shiftService,
        private DepartmentRepository $repository,
        private LocationService $locationService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws LocationClosedException
     * @throws DepartmentNameAlreadyTakenException
     * @throws LocationNotFoundException
     */
    public function create(DepartmentSaveDto $dto): Department
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): Department {
                $location = $this->locationService->getById($dto->locationId, LockMode::PESSIMISTIC_READ);
                $this->locationService->ensureOpen($location);

                $department = new Department($dto->name, $location);
                $this->repository->save($department, false);

                return $department;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws DepartmentClosedException
     * @throws DepartmentNameAlreadyTakenException
     * @throws DepartmentNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     */
    public function update(Department $department, DepartmentSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($department, $dto): void {
                $location = $this->locationService->getById(
                    $department->getLocation()->getId(),
                    LockMode::PESSIMISTIC_READ,
                );
                $department = $this->getById($department->getId(), LockMode::PESSIMISTIC_WRITE);
                $this->ensureOpen($department);
                $this->locationService->ensureOpen($location);

                $department->setName($dto->name);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws DepartmentAlreadyClosedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosureException
     */
    public function close(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $department = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if ($department->isClosed()) {
                throw new DepartmentAlreadyClosedException();
            }

            $this->closeDepartments([$department], new \DateTimeImmutable('today'), $actor);
        });
    }

    /**
     * @param list<Department> $departments
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosureException
     */
    private function closeDepartments(array $departments, \DateTimeImmutable $closedAt, User $actor): void
    {
        if ($departments === []) {
            return;
        }
        if ($this->shiftService->hasActiveForDepartments($departments)) {
            throw new DepartmentClosureException('В отделе есть заявка или открытая смена');
        }

        $this->employeeAssignmentService->endForDepartments($departments, $closedAt, $actor);
        foreach ($departments as $department) {
            $department->setClosedAt($closedAt);
        }
    }

    /**
     * @throws DepartmentAlreadyOpenException
     * @throws DepartmentNameAlreadyTakenException
     * @throws DepartmentNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     */
    public function reopen(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $department = $this->getById($id);
                $location = $this->locationService->getById(
                    $department->getLocation()->getId(),
                    LockMode::PESSIMISTIC_READ,
                );
                $department = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

                if (!$department->isClosed()) {
                    throw new DepartmentAlreadyOpenException();
                }

                $this->locationService->ensureOpen($location);
                $department->setClosedAt(null);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws DepartmentHasRelatedDataException
     * @throws DepartmentNotFoundException
     */
    public function delete(int $id): void
    {
        $department = $this->getById($id);

        try {
            $this->repository->remove($department);
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new DepartmentHasRelatedDataException($e);
        }
    }

    /**
     * @throws DepartmentNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withLocation = false): Department
    {
        $department = $withLocation
            ? $this->repository->findByIdWithLocation($id, $lockMode)
            : $this->repository->find($id, $lockMode);

        return $department ?? throw new DepartmentNotFoundException();
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(?array $locationIds, int $page, DepartmentFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByLocationIds($locationIds, $page, $filters);
    }

    /**
     * @throws DepartmentClosedException
     */
    public function ensureOpen(Department $department): void
    {
        if ($department->isClosed()) {
            throw new DepartmentClosedException();
        }
    }

    /**
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosureException
     */
    public function closeForLocation(Location $location, \DateTimeImmutable $closedAt, User $actor): void
    {
        $departments = $this->repository->findOpenByLocation(
            $location,
            LockMode::PESSIMISTIC_WRITE,
        );

        $this->closeDepartments($departments, $closedAt, $actor);
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): DepartmentNameAlreadyTakenException {
        /** @var DepartmentNameAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
