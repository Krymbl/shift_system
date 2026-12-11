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
use Doctrine\ORM\EntityManagerInterface;

final readonly class DepartmentService
{
    private const array UNIQUE_EXCEPTIONS = [
        'department_location_name_active_uniq' => DepartmentNameAlreadyTakenException::class,
    ];

    public function __construct(
        private DepartmentRepository $departmentRepository,
        private LocationService $locationService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws LocationClosedException
     * @throws DepartmentNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function create(DepartmentSaveDto $dto): Department
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): Department
            {
                $this->locationService->ensureOpen(
                    $this->locationService->getById($dto->location->getId(), LockMode::PESSIMISTIC_READ)
                );

                $department = new Department($dto->name, $dto->location);
                $this->departmentRepository->save($department);

                return $department;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws DepartmentClosedException
     * @throws DepartmentNameAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function update(Department $department, DepartmentSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($department, $dto): void
            {
                $department = $this->getById($department->getId(), lockMode: LockMode::PESSIMISTIC_WRITE);
                $this->ensureOpen($department);
                $this->locationService->ensureOpen($department->getLocation());

                $department->setName($dto->name);
            });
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
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $department = $this->getById($id, false, LockMode::PESSIMISTIC_WRITE);

            if ($department->isClosed()) {
                throw new DepartmentAlreadyClosedException();
            }

            $department->setClosedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws LocationClosedException
     * @throws DepartmentNotFoundException
     * @throws DepartmentAlreadyOpenException
     * @throws DepartmentNameAlreadyTakenException
     */
    public function reopen(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $department = $this->getById($id, lockMode: LockMode::PESSIMISTIC_WRITE);

                if (!$department->isClosed()) {
                    throw new DepartmentAlreadyOpenException();
                }

                $this->locationService->ensureOpen($department->getLocation());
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
