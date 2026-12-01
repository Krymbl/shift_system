<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Position;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyExistsException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasRelatedDataException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotEndedException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Repository\EmployeeAssignmentRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class EmployeeAssignmentService
{
    private const array UNIQUE_EXCEPTIONS = [
        'employee_assignment_active_uniq' => EmployeeAssignmentAlreadyExistsException::class,
    ];

    private const array RELATIONS = ['employee', 'position', 'department'];

    public function __construct(
        private EmployeeAssignmentRepository $employeeAssignmentRepository,
        private EntityManagerInterface $entityManager,
        private EmployeeService $employeeService,
        private PositionService $positionService,
        private DepartmentService $departmentService,
        private LocationService $locationService,
    ) {
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws EmployeeAssignmentAlreadyExistsException
     */
    public function create(EmployeeAssignmentSaveDto $dto): EmployeeAssignment
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): EmployeeAssignment {
                $this->ensureCanAssign(
                    $this->employeeService->getById($dto->employee->getId(), false),
                    $this->positionService->getById($dto->position->getId()),
                    $this->departmentService->getById($dto->department->getId())
                );

                $assignment = new EmployeeAssignment(
                    hourlyRate: $dto->hourlyRate,
                    employee: $dto->employee,
                    position: $dto->position,
                    department: $dto->department,
                    startedAt: new \DateTimeImmutable(),
                );

                $this->employeeAssignmentRepository->save($assignment, false);

                return $assignment;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }


    /**
     * @throws UniqueConstraintViolationException
     * @throws EmployeeAssignmentAlreadyExistsException
     * @throws EmployeeAssignmentEndedException
     */
    public function update(EmployeeAssignment $assignment, EmployeeAssignmentSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($assignment, $dto): void {
                $assignment = $this->getById($assignment->getId(), lockMode: LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotEnded($assignment);

                $assignment->setHourlyRate($dto->hourlyRate);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentHasRelatedDataException
     * @throws EmployeeAssignmentNotFoundException
     */
    public function delete(int $id): void
    {
        $assignment = $this->getById($id);

        try {
            $this->employeeAssignmentRepository->remove($assignment);
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new EmployeeAssignmentHasRelatedDataException($e);
        }
    }

    /**
     * @throws EmployeeAssignmentAlreadyEndedException
     * @throws EmployeeAssignmentNotFoundException
     */
    public function end(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $assignment = $this->getById($id, false, LockMode::PESSIMISTIC_WRITE);

            if ($assignment->isEnded()) {
                throw new EmployeeAssignmentAlreadyEndedException();
            }

            $assignment->setEndedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws EmployeeAssignmentNotEndedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws EmployeeAssignmentAlreadyExistsException
     */
    public function reinstate(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $assignment = $this->getById($id, lockMode: LockMode::PESSIMISTIC_WRITE);

                if (!$assignment->isEnded()) {
                    throw new EmployeeAssignmentNotEndedException();
                }

                $this->ensureCanAssign(
                    $assignment->getEmployee(),
                    $assignment->getPosition(),
                    $assignment->getDepartment(),
                );

                $assignment->setEndedAt(null);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     */
    public function getById(int $id, bool $withRelations = true, ?LockMode $lockMode = null): EmployeeAssignment
    {
        $assignment = $withRelations
            ? $this->employeeAssignmentRepository->findByIdWithRelations(
                $id,
                self::RELATIONS,
                $lockMode
            )
            : $this->employeeAssignmentRepository->find($id, $lockMode);

        if ($assignment === null) {
            throw new EmployeeAssignmentNotFoundException();
        }

        return $assignment;
    }

    public function getAll(bool $withRelations = true): array
    {
        return $withRelations
            ? $this->employeeAssignmentRepository->findAllWithRelations(self::RELATIONS)
            : $this->employeeAssignmentRepository->findAll();
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): EmployeeAssignmentAlreadyExistsException
    {
        /**
         * @var class-string<EmployeeAssignmentAlreadyExistsException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }

    /**
     * @throws EmployeeAssignmentEndedException
     */
    public function ensureNotEnded(EmployeeAssignment $assignment): void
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
     */
    private function ensureCanAssign(Employee $employee, Position $position, Department $department): void
    {
        $this->employeeService->ensureEmployed($employee);
        $this->positionService->ensureActive($position);
        $this->departmentService->ensureOpen($department);
        $this->locationService->ensureOpen($department->getLocation());
    }
}
