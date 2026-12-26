<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Dto\Filter\UserFilterDto;
use App\Identity\Dto\UserDto;
use App\Identity\Dto\UserFirstLoginDto;
use App\Identity\Dto\UserSaveDto;
use App\Identity\Dto\UserUpdateEmailDto;
use App\Identity\Dto\UserUpdatePasswordDto;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Exception\FirstLoginCodeUnavailableException;
use App\Identity\Exception\InvalidFirstLoginCodeException;
use App\Identity\Exception\UserActivationNotAllowedException;
use App\Identity\Exception\UserCredentialsChangedException;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserDeactivationNotAllowedException;
use App\Identity\Exception\UserDeletionNotAllowedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserHasRelatedDataException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Repository\UserRepository;
use App\Identity\Security\UserManagementPolicy;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class UserService
{
    private const array UNIQUE_EXCEPTIONS = [
        'users_email_unique' => UserEmailAlreadyTakenException::class,
        'users_phone_unique' => UserPhoneAlreadyTakenException::class,
    ];

    public function __construct(
        private UserManagementPolicy $managementPolicy,
        private UserRepository $repository,
        private UserPasswordHasherInterface $passwordHasher,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $auditLogger,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $sender,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $baseUri,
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
        $this->repository->save($user, false);

        return $user;
    }

    /**
     * @throws AccessDeniedException
     * @throws UserDeactivatedException
     * @throws UserPhoneAlreadyTakenException
     * @throws UserNotFoundException
     */
    public function update(int $id, UserSaveDto $dto, User $actor): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $dto, $actor): void {
                $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

                $this->ensureActive($user);

                if (!$this->managementPolicy->canEdit($actor, $user)) {
                    throw new AccessDeniedException();
                }

                $user->setPhone($dto->phone);
                $user->setLastName($dto->lastName);
                $user->setFirstName($dto->firstName);
                $user->setPatronymic($dto->patronymic);
                $user->setBirthday($dto->birthday);
                $user->setGender($dto->gender);
            });
        } catch (UniqueConstraintViolationException $e) {
            /** @noinspection PhpUnhandledExceptionInspection */
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UserCredentialsChangedException
     * @throws UserDeactivatedException
     * @throws UserEmailAlreadyTakenException
     * @throws UserNotFoundException
     */
    public function updateEmail(User $user, UserUpdateEmailDto $emailDto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($user, $emailDto): void {
                $email = $user->getEmail();
                $passwordHash = $user->getPassword();
                $lockedUser = $this->getById($user->getId(), LockMode::PESSIMISTIC_WRITE);
                $this->ensureActive($lockedUser);

                if ($email !== $lockedUser->getEmail() || !hash_equals($passwordHash, $lockedUser->getPassword())) {
                    throw new UserCredentialsChangedException();
                }

                $lockedUser->setEmail($emailDto->email);
            });
        } catch (UniqueConstraintViolationException $e) {
            /** @noinspection PhpUnhandledExceptionInspection */
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UserCredentialsChangedException
     * @throws UserDeactivatedException
     * @throws UserNotFoundException
     */
    public function updatePassword(User $user, UserUpdatePasswordDto $passwordDto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user, $passwordDto): void {
            $passwordHash = $user->getPassword();
            $lockedUser = $this->getById($user->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->ensureActive($lockedUser);

            if (!hash_equals($passwordHash, $lockedUser->getPassword())) {
                throw new UserCredentialsChangedException();
            }

            $lockedUser->setPassword($this->passwordHasher->hashPassword($lockedUser, $passwordDto->newPassword));
        });
    }

    /**
     * @throws UserDeactivationNotAllowedException
     * @throws UserNotFoundException
     */
    public function deactivate(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$this->managementPolicy->canDeactivate($actor, $user)) {
                throw new UserDeactivationNotAllowedException(
                    $user->isDeactivated()
                        ? 'Учётная запись уже деактивирована'
                        : 'Нельзя деактивировать учётную запись действующего сотрудника'
                );
            }

            if ($user->isFirstLoginPending()) {
                $user->setPassword(User::FIRST_LOGIN_PENDING);
            }
            $user->setDeactivatedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws UserActivationNotAllowedException
     * @throws UserNotFoundException
     */
    public function activate(int $id, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$this->managementPolicy->canActivate($actor, $user)) {
                throw new UserActivationNotAllowedException();
            }

            $user->setDeactivatedAt(null);
        });
    }

    public function removeProfileRole(User $account, Role $role): void
    {
        $account->removeRole($role);
        if ($role === Role::EMPLOYEE) {
            $account->removeRole(Role::ADMIN);
        }

        if ($account->isFirstLoginPending() && !$account->hasProfiles()) {
            /** @noinspection PhpUnhandledExceptionInspection */
            $this->repository->remove($account, false);
        }
    }

    /**
     * @throws UserNotFoundException
     * @throws UserDeletionNotAllowedException
     * @throws UserHasRelatedDataException
     */
    public function delete(int $id, User $actor): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
                $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
                if (!$this->managementPolicy->canDeleteAccount($actor, $user)) {
                    throw new UserDeletionNotAllowedException();
                }

                $this->repository->remove($user, false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new UserHasRelatedDataException($e);
        }
    }

    /**
     * @throws UserNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): User
    {
        return $this->repository->find($id, $lockMode) ?? throw new UserNotFoundException();
    }

    public function getPage(int $page, UserFilterDto $filters): WindowPage
    {
        $result = $this->repository->findPage($page, $filters);

        return new WindowPage(
            array_map(UserDto::fromUser(...), $result->getItems()),
            $result->getTotalCount(),
            $result->getWindow(),
        );
    }

    /**
     * @throws FirstLoginCodeUnavailableException
     * @throws UserNotFoundException
     */
    public function issueFirstLoginCode(int $id, User $actor): string
    {
        return $this->entityManager->wrapInTransaction(function () use ($id, $actor): string {
            $user = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            if (!$this->managementPolicy->canIssueFirstLoginCode($actor, $user)) {
                throw new FirstLoginCodeUnavailableException();
            }

            return $this->generateFirstLoginCode($user);
        });
    }

    public function sendFirstLoginCode(User $user, string $code): void
    {
        $email = new TemplatedEmail()
            ->from($this->sender)
            ->to($user->getEmail())
            ->subject('Первый вход в систему смен')
            ->htmlTemplate('identity/email/first_login.html.twig')
            ->context([
                'firstName' => $user->getFirstName(),
                'code' => $code,
                'loginUrl' => rtrim($this->baseUri, '/') . $this->urlGenerator->generate('first_login'),
            ]);

        $this->mailer->send($email);
    }

    private function generateFirstLoginCode(User $user): string
    {
        $code = bin2hex(random_bytes(24));
        $user->setPassword(User::FIRST_LOGIN_PENDING . ':' . (time() + 86400) . ':' . hash('sha256', $code));

        return $code;
    }

    /**
     * @throws InvalidFirstLoginCodeException
     */
    public function setInitialPassword(UserFirstLoginDto $dto): User
    {
        return $this->entityManager->wrapInTransaction(function () use ($dto): User {
            $user = $this->repository->findByEmail($dto->email, LockMode::PESSIMISTIC_WRITE)
                ?? throw new InvalidFirstLoginCodeException();

            $parts = explode(':', $user->getPassword());

            if (
                $user->isDeactivated() || count($parts) !== 3 || $parts[0] !== User::FIRST_LOGIN_PENDING
                || (int) $parts[1] <= time() || !hash_equals($parts[2], hash('sha256', $dto->code))
            ) {
                throw new InvalidFirstLoginCodeException();
            }

            $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));

            return $user;
        });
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
     * @throws UserDeactivatedException
     */
    public function setAdministrator(User $user, bool $enabled): void
    {
        if ($enabled) {
            $this->ensureActive($user);
            if (!$user->isAdmin() && $user->isFirstLoginPending()) {
                $user->setPassword(User::FIRST_LOGIN_PENDING);
            }
            $user->addRole(Role::ADMIN);
        } else {
            $user->removeRole(Role::ADMIN);
        }
    }

    /**
     * @throws UserEmailAlreadyTakenException
     * @throws UserPhoneAlreadyTakenException
     */
    public function createSuperAdmin(UserSaveDto $dto): string
    {
        try {
            [$user, $code] = $this->entityManager->wrapInTransaction(function () use ($dto): array {
                $user = $this->create($dto, Role::SUPER_ADMIN);

                return [$user, $this->generateFirstLoginCode($user)];
            });

            $this->auditLogger->info('Создан суперадминистратор', ['userId' => $user->getId()]);

            return $code;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    public function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): UserEmailAlreadyTakenException|UserPhoneAlreadyTakenException {
        /** @var UserEmailAlreadyTakenException|UserPhoneAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
