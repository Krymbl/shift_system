<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Identity\Enum\Role;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Service\UserService;
use App\Organization\Dto\EmployeeSaveDto;
use App\Organization\Entity\Employee;
use App\Organization\Exception\Employee\EmployeeAlreadyExistsException;
use App\Organization\Exception\Employee\EmployeeAlreadyFiredException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeHasRelatedDataException;
use App\Organization\Exception\Employee\EmployeeNotFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Repository\EmployeeRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class EmployeeService
{
    private const array UNIQUE_EXCEPTIONS = [
        'employee_user_unique' => EmployeeAlreadyExistsException::class,
    ];

    public function __construct(
        private EmployeeRepository $repository,
        private UserService $userService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UserEmailAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function create(EmployeeSaveDto $dto): Employee
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): Employee
            {
                $userDto = $dto->user;
                $user = $this->userService->create($userDto, Role::EMPLOYEE);

                $employee = new Employee(user: $user, hiredAt: new \DateTimeImmutable());
                $this->repository->save($employee, false);

                return $employee;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->userService->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UniqueConstraintViolationException
     * @throws UserDeactivatedException
     * @throws EmployeeFiredException
     */
    public function update(Employee $employee, EmployeeSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($employee, $dto): void {
            $employee = $this->getById($employee->getId(), lockMode: LockMode::PESSIMISTIC_WRITE);
            $this->ensureEmployed($employee);
            $this->userService->update($employee->getUser(), $dto->user);
        });

    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws EmployeeAlreadyExistsException
     * @throws UserDeactivatedException
     */
    public function link(int $userId): Employee
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($userId): Employee
            {
                $user = $this->userService->getById($userId, LockMode::PESSIMISTIC_WRITE);

                if ($this->repository->findOneBy(['user' => $user]) !== null) {
                    throw new EmployeeAlreadyExistsException();
                }

                $this->userService->ensureActive($user);

                $employee = new Employee(user: $user, hiredAt: new \DateTimeImmutable());
                $user->addRole(Role::EMPLOYEE);

                $this->repository->save($employee, false);

                return $employee;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws EmployeeHasRelatedDataException
     * todo будто если есть у юзера еще и аккаунта клиента, то надо спрашивать, удалять только сотрудника или полностью учетку с акком клиента
     */
    public function delete(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void
            {
                $employee = $this->getById($id, lockMode: LockMode::PESSIMISTIC_WRITE);

                $employee->getUser()->removeRole(Role::EMPLOYEE);
                $this->repository->remove($employee, false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new EmployeeHasRelatedDataException($e);
        }
    }

    /**
     * @throws EmployeeAlreadyFiredException
     * @throws EmployeeNotFoundException
     * todo Отказать при открытой смене как пропишу ShiftSeervice
     */
    public function fire(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $employee = $this->getById($id, false);

            if ($employee->isFired()) {
                throw new EmployeeAlreadyFiredException();
            }

            $employee->setFiredAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws EmployeeNotFiredException
     * @throws UserDeactivatedException
     */
    public function reinstate(int $employeeId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($employeeId): void {
            $employee = $this->getById($employeeId, lockMode: LockMode::PESSIMISTIC_WRITE);

            if (!$employee->isFired()) {
                throw new EmployeeNotFiredException();
            }

            $this->userService->ensureActive($employee->getUser());
            $employee->setFiredAt(null);
        });
    }

    /**
     * @throws EmployeeNotFoundException
     */
    public function getById(int $id, bool $withUser = true, ?LockMode $lockMode = null): Employee
    {
        $employee = $withUser
            ? $this->repository->findByIdWithUser($id, $lockMode)
            : $this->repository->find($id, $lockMode);

        if ($employee === null) {
            throw new EmployeeNotFoundException();
        }

        return $employee;
    }

    public function getByUserId(int $userId): Employee
    {
        return $this->repository->findBy(['user_id' => $userId]);
    }

    /**
     * todo возвращать DTO
     * @return list<Employee>
     */
    public function getAll(bool $withUser = true): array
    {
        return $withUser
            ? $this->repository->findAllWithUser()
            : $this->repository->findAll();
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): EmployeeAlreadyExistsException
    {
        /**
         * @var class-string<EmployeeAlreadyExistsException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }

    /**
     * @throws EmployeeFiredException
     */
    public function ensureEmployed(Employee $employee): void
    {
        if ($employee->isFired()) {
            throw new EmployeeFiredException();
        }
    }
}
