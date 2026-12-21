<?php

declare(strict_types=1);

namespace App\Shift\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Location;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Shift\Entity\Shift;
use App\Shift\Enum\ShiftStatus;
use App\Shift\Exception\ShiftAlreadyExistsException;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Repository\ShiftRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ShiftService
{
    private const array UNIQUE_EXCEPTIONS = [
        'shift_employee_active_uniq' => ShiftAlreadyExistsException::class,
    ];

    public function __construct(
        #[Autowire(lazy: true)]
        private EmployeeAssignmentService $employeeAssignmentService,
        private ShiftRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentEndedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeFiredException
     * @throws EmployeeNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     * @throws ShiftAlreadyExistsException
     */
    public function create(EmployeeAssignment $assignment): Shift
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($assignment): Shift {
                $this->employeeAssignmentService->ensureCanStartShift($assignment);

                $shift = new Shift($assignment);
                $this->repository->save($shift, false);

                return $shift;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosedException
     * @throws EmployeeAssignmentEndedException
     * @throws EmployeeFiredException
     * @throws LocationClosedException
     * @throws PositionArchivedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     */
    public function approve(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $shift = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureRequested($shift);
            $this->employeeAssignmentService->ensureCanStartShift($shift->getEmployeeAssignment());

            $shift->open($actor);
        });
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     */
    public function reject(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $shift = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureRequested($shift);

            $shift->reject($actor);
        });
    }

    /**
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     */
    public function withdraw(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $shift = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureRequested($shift);

            $this->repository->remove($shift, false);
        });
    }

    /** @throws ShiftNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null): Shift
    {
        return $this->repository->find($id, $lockMode) ?? throw new ShiftNotFoundException();
    }

    public function getPageByUser(User $user, int $page): WindowPage
    {
        return $this->repository->findPageByUser($user, $page);
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(?array $locationIds, int $page): WindowPage
    {
        return $this->repository->findPageByLocationIds($locationIds, $page);
    }

    /** @return list<Shift> */
    public function getOpenByLocation(Location $location): array
    {
        return $this->repository->findOpenByLocation($location);
    }

    /** @throws ShiftStateException */
    public function ensureOpen(Shift $shift): void
    {
        if (!$shift->isOpen()) {
            throw new ShiftStateException('Для этого действия нужна открытая смена');
        }
    }

    public function hasActiveForEmployee(Employee $employee): bool
    {
        return $this->repository->hasActiveForEmployee($employee);
    }

    public function hasActiveForDepartment(Department $department): bool
    {
        return $this->repository->hasActiveForDepartment($department);
    }

    public function hasActiveForAssignment(EmployeeAssignment $assignment): bool
    {
        return $this->repository->hasActiveForAssignment($assignment);
    }

    public function hasActiveForUser(User $user): bool
    {
        return $this->repository->hasActiveForUser($user);
    }

    /** @throws ShiftStateException */
    private function ensureRequested(Shift $shift): void
    {
        if ($shift->getStatus() !== ShiftStatus::REQUESTED) {
            throw new ShiftStateException('Решение по этой заявке уже принято');
        }
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): ShiftAlreadyExistsException {
        /** @var ShiftAlreadyExistsException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
