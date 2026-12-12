<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Identity\Dto\UserDto;
use App\Identity\Dto\UserFirstLoginDto;
use App\Identity\Dto\UserSaveDto;
use App\Identity\Dto\UserUpdateEmailDto;
use App\Identity\Dto\UserUpdatePasswordDto;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserHasActiveEmploymentException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Exception\UserAlreadyActiveException;
use App\Identity\Exception\UserAlreadyDeactivatedException;
use App\Identity\Exception\UserHasRelatedDataException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Repository\UserRepository;
use App\Organization\Service\EmployeeService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class UserService
{

    private const array UNIQUE_EXCEPTIONS = [
        'users_email_unique' => UserEmailAlreadyTakenException::class,
        'users_phone_unique' => UserPhoneAlreadyTakenException::class,
    ];

    public function __construct(
        private UserRepository $userRepository,
        #[Autowire(lazy: true)] private EmployeeService $employeeService,
        private UserPasswordHasherInterface $passwordHasher,
        private EntityManagerInterface $entityManager,
    )
    {
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function create(UserSaveDto $dto, Role $role): User
    {
        $user = new User(
            email: $dto->email,
            phone: $dto->phone,
            password: '!pending',
            role: $role,
            firstName: $dto->firstName,
            lastName: $dto->lastName,
            patronymic: $dto->patronymic,
            birthday: $dto->birthday,
            gender: $dto->gender,
        );
        $this->userRepository->save($user, false);

        return $user;
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UserDeactivatedException
     */
    public function update(User $user, UserSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($user, $dto): void
            {
                $user = $this->getById($user->getId(),LockMode::PESSIMISTIC_WRITE);

                $this->ensureActive($user);

                $user->setPhone($dto->phone);
                $user->setLastName($dto->lastName);
                $user->setFirstName($dto->firstName);
                $user->setPatronymic($dto->patronymic);
                $user->setBirthday($dto->birthday);
                $user->setGender($dto->gender);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UserEmailAlreadyTakenException
     * @throws UserDeactivatedException
     */
    public function updateEmail(User $user, UserUpdateEmailDto $emailDto): void
    {
        $this->ensureActive($user);

        $email = $emailDto->email;

        $user->setEmail($email);
        try {
            $this->userRepository->save($user);
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UserDeactivatedException
     */
    public function updatePassword(User $user, UserUpdatePasswordDto $passwordDto): void
    {
        $this->ensureActive($user);

        $user->setPassword($this->passwordHasher->hashPassword($user, $passwordDto->newPassword));
        $this->userRepository->save($user);
    }

    /**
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
     * @throws UserAlreadyActiveException
     * @throws UserNotFoundException
     */
    public function activate(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void
        {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$user->isDeactivated()) {
                throw new UserAlreadyActiveException();
            }

            $user->setDeactivatedAt(null);
        });
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @throws UserHasRelatedDataException
     */
    public function delete(User $user): void
    {
        try {
            $this->userRepository->remove($user);
        } catch (ForeignKeyConstraintViolationException $e) {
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
     * @throws UserNotInvitationException
     * @throws UserNotFoundException
     */
    public function issueFirstLoginCode(int $id): string
    {
        return $this->entityManager->wrapInTransaction(function () use ($id): ?string {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            if ($user->isDeactivated() || !str_starts_with($user->getPassword(), '!pending')) {
                throw new UserNotInvitationException();
            }

            $code = bin2hex(random_bytes(24));
            $user->setPassword('!pending:'.(time() + 86400).':'.hash('sha256', $code));

            return $code;
        });
    }

    /**
     * @throws UserNotFoundException
     * @throws UserActivateInvitationException
     */
    public function activateInvitation(UserFirstLoginDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($dto): void {
            $user = $this->userRepository->loadUserByIdentifier($dto->email) ?? throw new UserNotFoundException();

            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);

            $parts = explode(':', $user->getPassword());

            if ($user->isDeactivated() || count($parts) !== 3 || $parts[0] !== '!pending'
                || (int) $parts[1] <= time() || !hash_equals($parts[2], hash('sha256', $dto->code))) {
                throw new UserActivateInvitationException();
            }

            $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));
        });
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): UserEmailAlreadyTakenException|UserPhoneAlreadyTakenException
    {
        /**
         * @var class-string<UserEmailAlreadyTakenException|UserPhoneAlreadyTakenException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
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
     * @throws UserNotInvitationException
     */
    public function createSuperAdmin(UserSaveDto $dto): string
    {
        return $this->entityManager->wrapInTransaction(function () use ($dto): string {
            $user = $this->create($dto, Role::SUPER_ADMIN);
            $this->entityManager->flush();
            return $this->issueFirstLoginCode($user->getId());
        });
    }
}
