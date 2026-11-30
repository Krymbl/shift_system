<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssigmentAlreadyExistsException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssigmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssigmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasRelatedDataException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotEndedException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Repository\EmployeeAssignmentRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class EmployeeAssignmentService
{
    private const array UNIQUE_EXCEPTIONS = [
        'employee_assignment_active_uniq' => EmployeeAssigmentAlreadyExistsException::class,
    ];

    public function __construct(
        private EmployeeAssignmentRepository $employeeAssignmentRepository,
        private EntityManagerInterface $entityManager,
        private EmployeeService $employeeService,
        private PositionService $positionService,
        private DepartmentService $departmentService,
    ){}

    /**
     * @throws UniqueConstraintViolationException
     * @throws EmployeeAssigmentAlreadyExistsException
     */
    public function create(EmployeeAssignmentSaveDto $dto): EmployeeAssignment
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): EmployeeAssignment
            {
                $this->check($dto);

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
     * @throws EmployeeAssigmentAlreadyExistsException
     * @throws EmployeeAssigmentEndedException
     */
    public function update(EmployeeAssignment $assignment, EmployeeAssignmentSaveDto $dto): void
    {
        $this->ensureNotEnded($assignment);

        try {
            $this->entityManager->wrapInTransaction(function () use ($assignment, $dto): void
            {
                $this->check($dto);
                $assignment->setHourlyRate($dto->hourlyRate);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeAssignmentHasRelatedDataException
     * @throws EmployeeAssigmentNotFoundException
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
     * @throws EmployeeAssigmentNotFoundException
     */
    public function end(int $id): void
    {
        $assignment = $this->getById($id);

        if ($assignment->isEnded()) throw new EmployeeAssignmentAlreadyEndedException();

        $assignment->setEndedAt(new \DateTimeImmutable());
        $this->employeeAssignmentRepository->save($assignment);
    }

    /**
     * @throws EmployeeAssignmentNotEndedException
     * @throws EmployeeAssigmentNotFoundException
     */
    public function reinstate(int $id): void
    {
        $assignment = $this->getById($id);

        if (!$assignment->isEnded()) throw new EmployeeAssignmentNotEndedException();

        $assignment->setEndedAt(null);
        $this->employeeAssignmentRepository->save($assignment);
    }

    /**
     * @throws EmployeeAssigmentNotFoundException
     */
    public function getById(int $id, bool $withRelations = true): EmployeeAssignment
    {
        $assignment = $withRelations
            ? $this->employeeAssignmentRepository->findByIdWithRelations($id)
            : $this->employeeAssignmentRepository->find($id);

        if ($assignment === null) {
            throw new EmployeeAssigmentNotFoundException();
        }

        return $assignment;
    }

    public function getAll(bool $withRelations = true): array
    {
        return $withRelations
            ? $this->employeeAssignmentRepository->findAllWithRelations()
            : $this->employeeAssignmentRepository->findAll();
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): EmployeeAssigmentAlreadyExistsException
    {
        /**
         * @var class-string<EmployeeAssigmentAlreadyExistsException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }

    /**
     * @throws EmployeeAssigmentEndedException
     */
    public function ensureNotEnded(EmployeeAssignment $assignment): void
    {
        if ($assignment->isEnded()) {
            throw new EmployeeAssigmentEndedException();
        }
    }

    /**
     * @throws DepartmentClosedException
     * @throws EmployeeFiredException
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     * @throws EmployeeNotFoundException
     * @throws DepartmentNotFoundException
     */
    private function check(EmployeeAssignmentSaveDto $dto): void
    {
        $this->employeeService->ensureEmployed(
            $this->employeeService->getById($dto->employeeId, lockMode: LockMode::PESSIMISTIC_READ)
        );

        $this->positionService->ensureActive(
            $this->positionService->getById($dto->positionId, lockMode: LockMode::PESSIMISTIC_READ),
        );

        $this->departmentService->ensureOpen(
            $this->departmentService->getById($dto->departmentId, lockMode: LockMode::PESSIMISTIC_READ)
        );
    }
}
