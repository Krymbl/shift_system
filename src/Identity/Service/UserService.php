<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Dto\UserDto;
use App\Identity\Dto\UserFirstLoginDto;
use App\Identity\Dto\UserSaveDto;
use App\Identity\Dto\UserUpdateEmailDto;
use App\Identity\Dto\UserUpdatePasswordDto;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Exception\FirstLoginCodeUnavailableException;
use App\Identity\Exception\InvalidFirstLoginCodeException;
use App\Identity\Exception\UserAlreadyActiveException;
use App\Identity\Exception\UserAlreadyDeactivatedException;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserDeletionNotAllowedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserHasActiveEmploymentException;
use App\Identity\Exception\UserHasRelatedDataException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Repository\UserRepository;
use App\Organization\Service\EmployeeService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class UserService
{
    private const array UNIQUE_EXCEPTIONS = [
        'users_email_unique' => UserEmailAlreadyTakenException::class,
        'users_phone_unique' => UserPhoneAlreadyTakenException::class,
    ];

    public function __construct(
        private UserRepository $userRepository,
        #[Autowire(lazy: true)]
        private EmployeeService $employeeService,
        private UserPasswordHasherInterface $passwordHasher,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function create(UserSaveDto $dto, Role $role): User
    {
        $user = new User(
            email: $dto->email,
            phone: $dto->phone,
            password: User::FIRST_LOGIN_PENDING,
            role: $role,
            firstName: $dto->firstName,
            lastName: $dto->lastName,
            patronymic: $dto->patronymic,
            birthday: $dto->birthday,
            gender: $dto->gender,
        );
        /** @noinspection PhpUnhandledExceptionInspection */
        $this->userRepository->save($user, false);

        return $user;
    }

    /**
     * @noinspection PhpDocMissingThrowsInspection, PhpDocRedundantThrowsInspection
     * @throws UserPhoneAlreadyTakenException
     * @throws UserDeactivatedException
     * @throws UserNotFoundException
     */
    public function update(User $user, UserSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($user, $dto): void {
                $user = $this->getById($user->getId(), LockMode::PESSIMISTIC_WRITE);

                $this->ensureActive($user);

                $user->setPhone($dto->phone);
                $user->setLastName($dto->lastName);
                $user->setFirstName($dto->firstName);
                $user->setPatronymic($dto->patronymic);
                $user->setBirthday($dto->birthday);
                $user->setGender($dto->gender);
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (UniqueConstraintViolationException $e) {
            /** @noinspection PhpUnhandledExceptionInspection */
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @noinspection PhpDocMissingThrowsInspection, PhpDocRedundantThrowsInspection
     * @throws UserDeactivatedException
     * @throws UserEmailAlreadyTakenException
     * @throws UserNotFoundException
     */
    public function updateEmail(User $user, UserUpdateEmailDto $emailDto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($user, $emailDto): void {
                $lockedUser = $this->getById($user->getId(), LockMode::PESSIMISTIC_WRITE);
                $this->ensureActive($lockedUser);
                $lockedUser->setEmail($emailDto->email);
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (UniqueConstraintViolationException $e) {
            /** @noinspection PhpUnhandledExceptionInspection */
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UserDeactivatedException
     * @throws UserNotFoundException
     */
    public function updatePassword(User $user, UserUpdatePasswordDto $passwordDto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user, $passwordDto): void {
            $lockedUser = $this->getById($user->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureActive($lockedUser);
            $lockedUser->setPassword($this->passwordHasher->hashPassword($lockedUser, $passwordDto->newPassword));
        });
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UserAlreadyDeactivatedException
     * @throws UserHasActiveEmploymentException
     * @throws UserNotFoundException
     */
    public function deactivate(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if ($user->isDeactivated()) {
                throw new UserAlreadyDeactivatedException();
            }

            if ($this->employeeService->hasActiveEmployment($user)) {
                throw new UserHasActiveEmploymentException();
            }

            $user->setDeactivatedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UserAlreadyActiveException
     * @throws UserNotFoundException
     */
    public function activate(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$user->isDeactivated()) {
                throw new UserAlreadyActiveException();
            }

            $user->setDeactivatedAt(null);
        });
    }

    /**
     * Вызывается при удалении профиля внутри транзакции с блокировкой пользователя.
     */
    public function removeProfileRole(User $account, Role $role): void
    {
        $account->removeRole($role);
        if ($role === Role::EMPLOYEE) {
            $account->removeRole(Role::ADMIN);
        }

        if ($account->isFirstLoginPending() && $account->getRoles() === [Role::USER->value]) {
            /** @noinspection PhpUnhandledExceptionInspection */
            $this->userRepository->remove($account, false);
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UserNotFoundException
     * @throws UserDeletionNotAllowedException
     * @throws UserHasRelatedDataException
     */
    public function delete(int $id): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id): void {
                $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
                if (!$user->isFirstLoginPending()) {
                    throw new UserDeletionNotAllowedException();
                }
                $this->userRepository->remove($user, false);
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (ForeignKeyConstraintViolationException $e) {
            throw new UserHasRelatedDataException($e);
        }
    }

    /**
     * @throws UserNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): User
    {
        return $this->userRepository->find($id, $lockMode) ?? throw new UserNotFoundException();
    }

    /**
     * @return list<UserDto>
     */
    public function getAll(): array
    {
        $users = $this->userRepository->findAll();

        $result = [];
        foreach ($users as $user) {
            $result[] = UserDto::fromUser($user);
        }

        return $result;
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws FirstLoginCodeUnavailableException
     * @throws UserNotFoundException
     */
    public function issueFirstLoginCode(int $id): string
    {
        return $this->entityManager->wrapInTransaction(function () use ($id): string {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            if ($user->isDeactivated() || !$user->isFirstLoginPending()) {
                throw new FirstLoginCodeUnavailableException();
            }

            $code = bin2hex(random_bytes(24));
            $user->setPassword(User::FIRST_LOGIN_PENDING . ':' . (time() + 86400) . ':' . hash('sha256', $code));

            return $code;
        });
    }

    /**
     * @throws InvalidFirstLoginCodeException
     */
    public function setInitialPassword(UserFirstLoginDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($dto): void {
            $user = $this->userRepository->findByEmail($dto->email, LockMode::PESSIMISTIC_WRITE)
                ?? throw new InvalidFirstLoginCodeException();

            $parts = explode(':', $user->getPassword());

            if (
                $user->isDeactivated() || count($parts) !== 3 || $parts[0] !== User::FIRST_LOGIN_PENDING
                || (int) $parts[1] <= time() || !hash_equals($parts[2], hash('sha256', $dto->code))
            ) {
                throw new InvalidFirstLoginCodeException();
            }

            $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));
        });
    }

    public function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): UserEmailAlreadyTakenException|UserPhoneAlreadyTakenException {
        /** @var UserEmailAlreadyTakenException|UserPhoneAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }

    /**
     * @throws UserDeactivatedException
     */
    public function ensureActive(User $user): void
    {
        if ($user->isDeactivated()) {
            throw new UserDeactivatedException();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UserDeactivatedException
     * @throws UserNotFoundException
     */
    public function setRole(int $id, Role $role, bool $enabled): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $role, $enabled): void {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            if ($enabled) {
                $this->ensureActive($user);
                $user->addRole($role);
            } else {
                $user->removeRole($role);
            }
        });
    }

    /**
     * @throws UserEmailAlreadyTakenException
     * @throws UserPhoneAlreadyTakenException
     */
    public function createSuperAdmin(UserSaveDto $dto): string
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): string {
                $user = $this->create($dto, Role::SUPER_ADMIN);
                $this->userRepository->flush();

                return $this->issueFirstLoginCode($user->getId());
            });
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }
}
