<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Security\UserManagementPolicy;
use App\Identity\Service\UserService;
use App\Organization\Dto\EmployeeSaveDto;
use App\Organization\Dto\Filter\EmployeeFilterDto;
use App\Organization\Entity\Employee;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\Employee\EmployeeAlreadyExistsException;
use App\Organization\Exception\Employee\EmployeeAlreadyFiredException;
use App\Organization\Exception\Employee\EmployeeDeletionNotAllowedException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeHasActiveShiftException;
use App\Organization\Exception\Employee\EmployeeHasRelatedDataException;
use App\Organization\Exception\Employee\EmployeeLinkNotAllowedException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Employee\EmployeeReinstatementNotAllowedException;
use App\Organization\Repository\EmployeeRepository;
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

readonly class EmployeeService
{
    private const array UNIQUE_EXCEPTIONS = [
        'employee_user_unique' => EmployeeAlreadyExistsException::class,
    ];

    public function __construct(
        private EmployeeManagementPolicy $employeePolicy,
        #[Autowire(lazy: true)]
        private ShiftService $shiftService,
        private EmployeeRepository $repository,
        #[Autowire(lazy: true)]
        private EmployeeAssignmentService $employeeAssignmentService,
        private UserService $userService,
        private UserManagementPolicy $managementPolicy,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UserEmailAlreadyTakenException
     */
    public function create(EmployeeSaveDto $dto): Employee
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): Employee {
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
     * @throws AccessDeniedException
     * @throws EmployeeFiredException
     * @throws EmployeeNotFoundException
     * @throws UserDeactivatedException
     * @throws UserPhoneAlreadyTakenException
     */
    public function update(int $id, EmployeeSaveDto $dto, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $dto, $actor): void {
            $employee = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $this->ensureEmployed($employee);
            $this->userService->update($employee->getUser()->getId(), $dto->user, $actor);
        });
    }

    /**
     * @throws EmployeeAlreadyExistsException
     * @throws EmployeeLinkNotAllowedException
     * @throws UserNotFoundException
     */
    public function link(int $userId, User $actor): Employee
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($userId, $actor): Employee {
                $user = $this->userService->getById($userId, LockMode::PESSIMISTIC_WRITE);
                if (!$this->managementPolicy->canLinkEmployee($actor, $user)) {
                    throw new EmployeeLinkNotAllowedException();
                }

                $employee = new Employee(user: $user, hiredAt: new \DateTimeImmutable());
                $user->addRole(Role::EMPLOYEE);

                $this->repository->save($employee, false);

                return $employee;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    public function hasRelatedData(Employee $employee): bool
    {
        return $employee->getBalance() !== 0 || $this->repository->hasRelatedData($employee);
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws EmployeeDeletionNotAllowedException
     * @throws EmployeeHasRelatedDataException
     */
    public function delete(int $id, User $actor): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
                $employee = $this->getById($id, LockMode::PESSIMISTIC_WRITE, withUser: true);
                $account = $employee->getUser();
                if (!$this->managementPolicy->canDeleteProfile($actor, $account)) {
                    throw new EmployeeDeletionNotAllowedException();
                }
                if ($employee->getBalance() !== 0) {
                    throw new EmployeeHasRelatedDataException();
                }

                $this->repository->remove($employee, false);
                $this->userService->removeProfileRole($account, Role::EMPLOYEE);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new EmployeeHasRelatedDataException($e);
        }
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentDateException
     * @throws EmployeeHasActiveShiftException
     * @throws EmployeeAlreadyFiredException
     * @throws EmployeeNotFoundException
     */
    public function fire(int $id, User $actor): void
    {
        $wasAdmin = $this->entityManager->wrapInTransaction(function () use ($id, $actor): bool {
            $employee = $this->getById($id, LockMode::PESSIMISTIC_WRITE, withUser: true);

            if ($employee->isFired()) {
                throw new EmployeeAlreadyFiredException();
            }

            if (!$this->employeePolicy->canFire($actor, $employee)) {
                throw new AccessDeniedException();
            }

            if ($this->shiftService->hasActiveForEmployee($employee)) {
                throw new EmployeeHasActiveShiftException(
                    'Перед увольнением отклоните заявку или закройте смену сотрудника'
                );
            }
            $firedAt = new \DateTimeImmutable();
            $this->employeeAssignmentService->endForEmployee($employee, $firedAt);
            $employee->setFiredAt($firedAt);
            $wasAdmin = $employee->getUser()->isAdmin();
            $this->userService->setAdministrator($employee->getUser(), false);

            return $wasAdmin;
        });

        if ($wasAdmin) {
            $this->logAdministratorChange($id, false, $actor);
        }
    }

    /**
     * @throws EmployeeReinstatementNotAllowedException
     * @throws EmployeeNotFoundException
     */
    public function reinstate(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $employee = $this->getById($id, LockMode::PESSIMISTIC_WRITE, withUser: true);

            if (!$this->employeePolicy->canReinstate($actor, $employee)) {
                throw new EmployeeReinstatementNotAllowedException(match (true) {
                    !$employee->isFired() => 'Сотрудник уже работает',
                    $employee->getUser()->isDeactivated() => 'Сначала активируйте учётную запись сотрудника',
                    default => 'Восстановление этого сотрудника недоступно',
                });
            }

            $employee->setFiredAt(null);
        });
    }

    /**
     * @throws EmployeeNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null, bool $withUser = false): Employee
    {
        $employee = $withUser
            ? $this->repository->findByIdWithUser($id, $lockMode)
            : $this->repository->find($id, $lockMode);

        return $employee ?? throw new EmployeeNotFoundException();
    }

    /** @throws EmployeeNotFoundException */
    public function getByUser(User $user): Employee
    {
        return $this->repository->findOneBy(['user' => $user]) ?? throw new EmployeeNotFoundException();
    }

    public function getPage(int $page, EmployeeFilterDto $filters): WindowPage
    {
        return $this->repository->findPage($page, $filters);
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

    public function hasActiveEmployment(User $user): bool
    {
        return $this->repository->hasActiveEmployment($user);
    }

    /**
     * @throws EmployeeFiredException
     * @throws EmployeeNotFoundException
     * @throws UserDeactivatedException
     */
    public function setAdministrator(int $id, bool $enabled, User $actor): void
    {
        $changed = $this->entityManager->wrapInTransaction(function () use ($id, $enabled): bool {
            $employee = $this->getById($id, LockMode::PESSIMISTIC_WRITE, withUser: true);
            if ($enabled) {
                $this->ensureEmployed($employee);
            }
            $changed = $employee->getUser()->isAdmin() !== $enabled;
            $this->userService->setAdministrator($employee->getUser(), $enabled);

            return $changed;
        });

        if ($changed) {
            $this->logAdministratorChange($id, $enabled, $actor);
        }
    }

    private function logAdministratorChange(int $id, bool $enabled, User $actor): void
    {
        $this->auditLogger->info('Изменены права администратора', [
            'actorId' => $actor->getId(),
            'employeeId' => $id,
            'enabled' => $enabled,
        ]);
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): EmployeeAlreadyExistsException {
        /** @var EmployeeAlreadyExistsException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
