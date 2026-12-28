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
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Security\EmployeeOwnershipPolicy;
use App\Organization\Service\EmployeeAssignmentService;
use App\Shift\Dto\Filter\ShiftFilterDto;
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
        private EmployeeOwnershipPolicy $ownership,
        private ShiftRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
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
     * @throws DepartmentClosedException
     * @throws EmployeeAssignmentEndedException
     * @throws EmployeeFiredException
     * @throws LocationClosedException
     * @throws PositionArchivedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     */
    public function approve(int $id, User $actor, string $confirmedRate = ''): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor, $confirmedRate): void {
            $shift = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureRequested($shift);

            $assignment = $shift->getEmployeeAssignment();
            $this->employeeAssignmentService->ensureCanStartShift($assignment);

            if (
                $this->ownership->isOwner($actor, $shift->getEmployee())
                && $confirmedRate !== (string) $assignment->getHourlyRate()
            ) {
                throw new ShiftStateException('Подтвердите открытие собственной смены с актуальной ставкой');
            }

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

    /** @param list<int>|null $locationIds */
    public function getActiveByUser(User $user, ?array $locationIds = null): ?Shift
    {
        return $this->repository->findActiveByUser($user, $locationIds);
    }

    public function getLatestStatusByUser(User $user): ?ShiftStatus
    {
        return $this->repository->findLatestStatusByUser($user);
    }

    /** @param list<int>|null $locationIds */
    public function hasHistoryByUser(User $user, ?array $locationIds): bool
    {
        return $this->repository->hasHistoryByUser($user, $locationIds);
    }

    public function getPageByUser(User $user, int $page, ShiftFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByUser($user, $page, $filters);
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(?array $locationIds, int $page, ShiftFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByLocationIds($locationIds, $page, $filters);
    }

    public function countFreeAtLocation(int $locationId): int
    {
        return $this->repository->countFreeAtLocation($locationId);
    }

    public function hasOpenAtLocation(Location $location): bool
    {
        return $this->repository->hasOpenAtLocation($location);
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

    /** @param non-empty-list<Department> $departments */
    public function hasActiveForDepartments(array $departments): bool
    {
        return $this->repository->hasActiveForDepartments($departments);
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

    public function countOpenAtLocation(Location $location): int
    {
        return $this->repository->countOpenAtLocation($location);
    }

    /** @param list<int>|null $locationIds */
    public function getOpenForAssignment(int $id, ?array $locationIds): ?Shift
    {
        return $this->repository->findOpenForAssignment($id, $locationIds);
    }
}
