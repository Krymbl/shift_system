<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Dto\Filter\EmployeeAssignmentFilterDto;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Location;
use App\Organization\Entity\Position;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentClosureException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyExistsException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasActiveShiftException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasRelatedDataException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentTransferException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Repository\EmployeeAssignmentRepository;
use App\Organization\Security\EmployeeManagementPolicy;
use App\Shift\Service\ShiftService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class EmployeeAssignmentService
{
    private const array UNIQUE_EXCEPTIONS = [
        'employee_assignment_active_uniq' => EmployeeAssignmentAlreadyExistsException::class,
    ];

    public function __construct(
        #[Autowire(lazy: true)]
        private ShiftService $shiftService,
        private EmployeeAssignmentRepository $repository,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
        private EmployeeService $employeeService,
        private EmployeeManagementPolicy $employeePolicy,
        private PositionService $positionService,
        private DepartmentService $departmentService,
        private LocationService $locationService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentDateException
     * @throws DepartmentClosedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentAlreadyExistsException
     * @throws EmployeeFiredException
     * @throws EmployeeNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     */
    public function create(EmployeeAssignmentSaveDto $dto, User $actor): EmployeeAssignment
    {
        try {
            $assignment = $this->entityManager->wrapInTransaction(function () use ($dto, $actor): EmployeeAssignment {
                $relations = $this->loadAndValidateRelations(
                    $dto->employeeId,
                    $dto->positionId,
                    $dto->departmentId,
                    withUser: true,
                );
                $this->ensureCanManageAssignments($actor, $relations['employee']);

                return $this->createAssignment(...$relations, hourlyRate: $dto->hourlyRate);
            });

            $this->logHourlyRate($actor, $assignment->getId(), $assignment->getHourlyRate());

            return $assignment;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeNotFoundException
     */
    private function lockAssignment(int $id): EmployeeAssignment
    {
        $assignment = $this->getById($id);
        $this->employeeService->getById(
            $assignment->getEmployee()->getId(),
            LockMode::PESSIMISTIC_READ,
            withUser: true,
        );

        return $this->getById($id, LockMode::PESSIMISTIC_WRITE);
    }

    /** @throws AccessDeniedException */
    private function ensureCanManageAssignments(User $actor, Employee $employee): void
    {
        if (!$this->employeePolicy->canManageAssignments($actor, $employee)) {
            throw new AccessDeniedException();
        }
    }

    /**
     * @throws EmployeeAssignmentDateException
     */
    private function createAssignment(
        Employee $employee,
        Position $position,
        Department $department,
        int $hourlyRate,
    ): EmployeeAssignment {
        if ($employee->getHiredAt()->setTime(0, 0) > new \DateTimeImmutable('today')) {
            throw new EmployeeAssignmentDateException('Назначение не может начаться раньше даты приёма на работу');
        }

        $assignment = new EmployeeAssignment(
            hourlyRate: $hourlyRate,
            employee: $employee,
            position: $position,
            department: $department,
            startedAt: new \DateTimeImmutable('today'),
        );
        /** @noinspection PhpUnhandledExceptionInspection */
        $this->repository->save($assignment, false);

        return $assignment;
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeAssignmentEndedException
     * @throws EmployeeNotFoundException
     */
    public function update(int $id, EmployeeAssignmentSaveDto $dto, User $actor): void
    {
        $previousRate = $this->entityManager->wrapInTransaction(function () use ($id, $dto, $actor): int {
            $assignment = $this->lockAssignment($id);
            $this->ensureCanManageAssignments($actor, $assignment->getEmployee());
            $this->ensureNotEnded($assignment);
            $previousRate = $assignment->getHourlyRate();
            $assignment->setHourlyRate($dto->hourlyRate);

            return $previousRate;
        });

        if ($previousRate !== $dto->hourlyRate) {
            $this->logHourlyRate($actor, $id, $dto->hourlyRate, $previousRate);
        }
    }

    private function logHourlyRate(User $actor, int $id, int $rate, ?int $previousRate = null): void
    {
        $this->auditLogger->info('Установлена почасовая ставка', [
            'actorId' => $actor->getId(),
            'assignmentId' => $id,
            'previousRate' => $previousRate,
            'hourlyRate' => $rate,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     * @throws EmployeeAssignmentHasRelatedDataException
     * @throws EmployeeAssignmentNotFoundException
     */
    public function delete(int $id, User $actor): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
                $assignment = $this->lockAssignment($id);
                $this->ensureCanManageAssignments($actor, $assignment->getEmployee());
                $this->repository->remove($assignment, false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new EmployeeAssignmentHasRelatedDataException($e);
        }
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     * @throws EmployeeAssignmentAlreadyEndedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeAssignmentDateException
     * @throws EmployeeAssignmentHasActiveShiftException
     */
    public function end(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $assignment = $this->lockAssignment($id);
            if (!$this->employeePolicy->canEndAssignment($actor, $assignment->getEmployee())) {
                throw new AccessDeniedException();
            }

            if ($assignment->isEnded()) {
                throw new EmployeeAssignmentAlreadyEndedException();
            }

            $this->endAssignment($assignment, new \DateTimeImmutable('today'));
        });
    }

    /**
     * @throws EmployeeAssignmentDateException
     * @throws EmployeeAssignmentHasActiveShiftException
     */
    private function endAssignment(EmployeeAssignment $assignment, \DateTimeImmutable $endedAt): void
    {
        if ($this->shiftService->hasActiveForAssignment($assignment)) {
            throw new EmployeeAssignmentHasActiveShiftException(
                'Сначала отклоните заявку или закройте смену по этому назначению'
            );
        }
        $this->setEndDate($assignment, $endedAt);
    }

    /** @throws EmployeeAssignmentDateException */
    private function setEndDate(EmployeeAssignment $assignment, \DateTimeImmutable $endedAt): void
    {
        $day = $endedAt->setTime(0, 0);
        if ($day < $assignment->getStartedAt()->setTime(0, 0) || $day > new \DateTimeImmutable('today')) {
            throw new EmployeeAssignmentDateException(
                'Дата окончания назначения должна быть между датой начала и сегодняшним днём'
            );
        }
        $assignment->setEndedAt($day);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentClosedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentAlreadyExistsException
     * @throws EmployeeAssignmentNotEndedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeFiredException
     * @throws EmployeeNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     */
    public function reinstate(int $id, User $actor): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
                $assignment = $this->getById($id);
                $relations = $this->loadAndValidateRelations(
                    $assignment->getEmployee()->getId(),
                    $assignment->getPosition()->getId(),
                    $assignment->getDepartment()->getId(),
                    withUser: true,
                );
                $this->ensureCanManageAssignments($actor, $relations['employee']);
                $assignment = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

                if (!$assignment->isEnded()) {
                    throw new EmployeeAssignmentNotEndedException();
                }

                $assignment->setEndedAt(null);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withRelations = false): EmployeeAssignment
    {
        $assignment = $withRelations && $lockMode === null
            ? $this->repository->findByIdWithRelations($id)
            : $this->repository->find($id, $lockMode);

        return $assignment ?? throw new EmployeeAssignmentNotFoundException();
    }

    /** @param list<int>|null $locationIds */
    public function getPageByLocationIds(
        ?array $locationIds,
        int $page,
        EmployeeAssignmentFilterDto $filters,
    ): WindowPage {
        return $this->repository->findPageByLocationIds($locationIds, $page, $filters);
    }

    /**
     * @throws EmployeeAssignmentEndedException
     */
    private function ensureNotEnded(EmployeeAssignment $assignment): void
    {
        if ($assignment->isEnded()) {
            throw new EmployeeAssignmentEndedException();
        }
    }

    /**
     * @throws DepartmentClosedException
     * @throws EmployeeFiredException
     * @throws PositionArchivedException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws EmployeeNotFoundException
     * @throws DepartmentNotFoundException
     * @throws PositionNotFoundException
     * @return array{employee: Employee, position: Position, department: Department}
     */
    private function loadAndValidateRelations(
        int $employeeId,
        int $positionId,
        int $departmentId,
        bool $withUser = false,
    ): array {
        $department = $this->departmentService->getById($departmentId);

        // Единый порядок блокировок при назначении, переводе, восстановлении и открытии смены.
        $mode = LockMode::PESSIMISTIC_READ;
        $location = $this->locationService->getById($department->getLocation()->getId(), $mode);
        $employee = $this->employeeService->getById($employeeId, $mode, withUser: $withUser);
        $department = $this->departmentService->getById($departmentId, $mode);
        $position = $this->positionService->getById($positionId, $mode);

        $this->locationService->ensureOpen($location);
        $this->employeeService->ensureEmployed($employee);
        $this->positionService->ensureNotArchived($position);
        $this->departmentService->ensureOpen($department);

        return [
            'employee' => $employee,
            'position' => $position,
            'department' => $department,
        ];
    }

    /** @return list<EmployeeAssignment> */
    public function getActiveByUser(User $user): array
    {
        return $this->repository->findActiveByUser($user);
    }

    /** @throws EmployeeAssignmentDateException */
    public function endForEmployee(Employee $employee, \DateTimeImmutable $endedAt): void
    {
        $assignments = $this->repository->findActiveByEmployee(
            $employee,
            LockMode::PESSIMISTIC_WRITE,
        );

        foreach ($assignments as $assignment) {
            $this->setEndDate($assignment, $endedAt);
        }
    }

    /**
     * @param non-empty-list<Department> $departments
     * @throws DepartmentClosureException
     * @throws EmployeeAssignmentDateException
     */
    public function endForDepartments(array $departments, \DateTimeImmutable $endedAt, User $actor): void
    {
        $assignments = $this->repository->findActiveByDepartments($departments, LockMode::PESSIMISTIC_WRITE);
        foreach ($assignments as $assignment) {
            if (!$this->employeePolicy->canEndAssignment($actor, $assignment->getEmployee())) {
                throw new DepartmentClosureException(
                    'Завершить назначения другого администратора может только суперадминистратор',
                );
            }
            $this->setEndDate($assignment, $endedAt);
        }
    }

    public function hasActiveForPosition(Position $position): bool
    {
        return $this->repository->hasActiveForPosition($position);
    }

    public function hasActiveAssignmentAtLocation(User $user, Location $location): bool
    {
        return $this->repository->hasActiveAssignmentAtLocation($user, $location);
    }

    /** @return list<int>|null null означает доступ ко всем точкам. */
    public function getAccessibleLocationIds(User $user, ?int $locationId = null): ?array
    {
        if ($user->isDeactivated()) {
            return [];
        }
        if ($user->isSuperAdmin()) {
            return $locationId === null ? null : [$locationId];
        }
        if (!$user->isAdmin()) {
            return [];
        }

        $ids = $this->getActiveLocationIdsByUser($user);
        if ($locationId === null) {
            return $ids;
        }

        return in_array($locationId, $ids, true) ? [$locationId] : [];
    }

    /** @return list<int> */
    public function getActiveLocationIdsByUser(User $user): array
    {
        return $this->repository->findActiveLocationIdsByUser($user);
    }

    public function sharesActiveLocation(User $actor, Employee $employee): bool
    {
        return $this->repository->sharesActiveLocation($actor, $employee);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentDateException
     * @throws EmployeeAssignmentHasActiveShiftException
     * @throws EmployeeAssignmentTransferException
     * @throws DepartmentClosedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentAlreadyExistsException
     * @throws EmployeeAssignmentEndedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeFiredException
     * @throws EmployeeNotFoundException
     * @throws LocationClosedException
     * @throws LocationNotFoundException
     * @throws PositionArchivedException
     * @throws PositionNotFoundException
     */
    public function transfer(int $id, EmployeeAssignmentSaveDto $dto, User $actor): EmployeeAssignment
    {
        try {
            $assignment = $this->entityManager->wrapInTransaction(function () use (
                $id,
                $dto,
                $actor,
            ): EmployeeAssignment {
                $current = $this->getById($id);
                $relations = $this->loadAndValidateRelations(
                    $current->getEmployee()->getId(),
                    $dto->positionId,
                    $dto->departmentId,
                    withUser: true,
                );
                $this->ensureCanManageAssignments($actor, $relations['employee']);
                $current = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotEnded($current);

                if (
                    $current->getDepartment()->getId() === $dto->departmentId
                    && $current->getPosition()->getId() === $dto->positionId
                ) {
                    throw new EmployeeAssignmentTransferException('Для перевода выберите другой отдел или должность');
                }

                $this->endAssignment($current, new \DateTimeImmutable('today'));

                return $this->createAssignment(...$relations, hourlyRate: $dto->hourlyRate);
            });

            $this->logHourlyRate($actor, $assignment->getId(), $assignment->getHourlyRate());

            return $assignment;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeAssignmentEndedException
     * @throws LocationNotFoundException
     * @throws EmployeeNotFoundException
     * @throws DepartmentNotFoundException
     * @throws PositionNotFoundException
     * @throws DepartmentClosedException
     * @throws EmployeeFiredException
     * @throws PositionArchivedException
     * @throws LocationClosedException
     */
    public function ensureCanStartShift(EmployeeAssignment $assignment): void
    {
        $this->loadAndValidateRelations(
            $assignment->getEmployee()->getId(),
            $assignment->getPosition()->getId(),
            $assignment->getDepartment()->getId(),
        );
        $assignment = $this->getById($assignment->getId(), LockMode::PESSIMISTIC_READ);
        $this->ensureNotEnded($assignment);
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): EmployeeAssignmentAlreadyExistsException {
        /** @var EmployeeAssignmentAlreadyExistsException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }

    public function countEmployeesAtLocation(Location $location): int
    {
        return $this->repository->countEmployeesAtLocation($location);
    }

    /**
     * @param list<Employee> $employees
     * @return array<int, array{locationName: string, positionName: string, shiftId: ?int, count: int}>
     */
    public function getActiveSummariesByEmployee(array $employees, User $actor, ?int $locationId = null): array
    {
        if ($employees === []) {
            return [];
        }

        $locationIds = $this->getAccessibleLocationIds($actor, $locationId);
        $rows = $this->repository->findActiveSummaries($employees, $locationIds);
        $summaries = [];
        foreach ($rows as $row) {
            $id = $row['employeeId'];
            $count = ($summaries[$id]['count'] ?? 0) + 1;
            if ($count === 1 || $row['shiftId'] !== null) {
                $summaries[$id] = $row;
            }
            $summaries[$id]['count'] = $count;
        }

        return $summaries;
    }
}
