<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Organization\Dto\DepartmentSaveDto;
use App\Organization\Entity\Department;
use App\Organization\Exception\Department\DepartmentAlreadyClosedException;
use App\Organization\Exception\Department\DepartmentAlreadyOpenException;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentHasRelatedDataException;
use App\Organization\Exception\Department\DepartmentNameAlreadyTakenException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Repository\DepartmentRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;

final readonly class DepartmentService
{
    private const array UNIQUE_EXCEPTIONS = [
        'department_location_name_active_uniq' => DepartmentNameAlreadyTakenException::class,
    ];

    public function __construct(
        private DepartmentRepository $departmentRepository,
        private LocationService $locationService,
    ) {
    }

    /**
     * @throws LocationClosedException
     * @throws DepartmentNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function create(DepartmentSaveDto $dto): Department
    {
        $this->locationService->ensureOpen($dto->location);

        try {
            $department = new Department($dto->name, $dto->location);
            $this->departmentRepository->save($department);
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }

        return $department;
    }

    /**
     * @throws DepartmentClosedException
     * @throws DepartmentNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function update(Department $department, DepartmentSaveDto $dto): void
    {
        $this->ensureOpen($department);

        try {
            $department->setName($dto->name);
            $this->departmentRepository->save($department);
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws DepartmentAlreadyClosedException
     * @throws DepartmentNotFoundException
     */
    public function close(int $id): void
    {
        $department = $this->getById($id);

        if ($department->isClosed()) {
            throw new DepartmentAlreadyClosedException();
        }

        $department->setClosedAt(new \DateTimeImmutable());
        $this->departmentRepository->save($department);
    }

    /**
     * @throws LocationClosedException
     * @throws DepartmentNotFoundException
     * @throws DepartmentAlreadyOpenException
     * @throws DepartmentNameAlreadyTakenException
     */
    public function reopen(int $id): void
    {
        $department = $this->getById($id);

        if (!$department->isClosed()) {
            throw new DepartmentAlreadyOpenException();
        }

        $this->locationService->ensureOpen($department->getLocation());

        $department->setClosedAt(null);
        try {
            $this->departmentRepository->save($department);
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
        $department = $this->getById($id, false);

        try {
            $this->departmentRepository->remove($department);
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new DepartmentHasRelatedDataException($e);
        }
    }

    /**
     * @throws DepartmentNotFoundException
     */
    public function getById(int $id, bool $withLocation = true, ?LockMode $lockMode = null): Department
    {
        $department = $withLocation
            ? $this->departmentRepository->findByIdWithLocation($id, $lockMode)
            : $this->departmentRepository->find($id, $lockMode);

        if ($department === null) {
            throw new DepartmentNotFoundException();
        }

        return $department;
    }

    /** @return list<Department> */
    public function getAll(bool $withLocation = true): array
    {
        return $withLocation
            ? $this->departmentRepository->findAllWithLocation()
            : $this->departmentRepository->findAll();
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): DepartmentNameAlreadyTakenException
    {
        /**
         * @var class-string<DepartmentNameAlreadyTakenException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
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
}
