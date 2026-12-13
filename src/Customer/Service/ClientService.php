<?php

declare(strict_types=1);

namespace App\Customer\Service;

use App\Customer\Dto\ClientDto;
use App\Customer\Dto\ClientLinkDto;
use App\Customer\Dto\ClientSaveDto;
use App\Customer\Entity\Client;
use App\Customer\Exception\ClientAlreadyExistsException;
use App\Customer\Exception\ClientDeletionNotAllowedException;
use App\Customer\Exception\ClientHasRelatedDataException;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Repository\ClientRepository;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Security\ProfileRemovalPolicy;
use App\Identity\Service\UserService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ClientService
{
    private const array UNIQUE_EXCEPTIONS = [
        'client_user_unique' => ClientAlreadyExistsException::class,
    ];

    public function __construct(
        private ClientRepository $repository,
        private UserService $userService,
        #[Autowire(lazy: true)]
        private ProfileRemovalPolicy $removalPolicy,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UserEmailAlreadyTakenException
     * @throws UniqueConstraintViolationException
     */
    public function create(ClientSaveDto $dto): Client
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto): Client {
                $userDto = $dto->user;
                $user = $this->userService->create($userDto, Role::CLIENT);

                $client = new Client(user: $user, note: $dto->note);
                $this->repository->save($client, false);

                return $client;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->userService->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UniqueConstraintViolationException
     * @throws UserDeactivatedException
     * @throws ClientNotFoundException
     * @throws UserNotFoundException
     */
    public function update(Client $client, ClientSaveDto $dto): void
    {
        $this->entityManager->wrapInTransaction(function () use ($client, $dto): void {
            $client = $this->getById($client->getId(), lockMode: LockMode::PESSIMISTIC_WRITE);

            $user = $client->getUser();
            $this->userService->ensureActive($user);

            $client->setNote($dto->note);
            $this->userService->update($user, $dto->user);
        });
    }

    /**
     * @throws UserNotFoundException
     * @throws ClientAlreadyExistsException
     * @throws UniqueConstraintViolationException
     * @throws UserDeactivatedException
     */
    public function link(ClientLinkDto $dto, int $userId): Client
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto, $userId): Client {
                $user = $this->userService->getById($userId, LockMode::PESSIMISTIC_WRITE);

                if ($this->repository->findOneBy(['user' => $user]) !== null) {
                    throw new ClientAlreadyExistsException();
                }

                $this->userService->ensureActive($user);

                $client = new Client(user: $user, note: $dto->note);
                $user->addRole(Role::CLIENT);

                $this->repository->save($client, false);

                return $client;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    public function hasRelatedData(Client $client): bool
    {
        return $this->repository->hasRelatedData($client);
    }

    /**
     * @throws ClientNotFoundException
     * @throws ClientDeletionNotAllowedException
     * @throws ClientHasRelatedDataException
     */
    public function delete(int $id, User $actor): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $actor): void {
                $client = $this->getById($id, lockMode: LockMode::PESSIMISTIC_WRITE);
                $account = $client->getUser();
                if (!$this->removalPolicy->canRemove($actor, $account, Role::CLIENT)) {
                    throw new ClientDeletionNotAllowedException();
                }

                $this->repository->remove($client, false);
                $this->userService->removeProfileRole($account, Role::CLIENT);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new ClientHasRelatedDataException($e);
        }
    }

    /**
     * @throws ClientNotFoundException
     */
    public function getById(int $id, bool $withUser = true, ?LockMode $lockMode = null): Client
    {
        return ($withUser
            ? $this->repository->findByIdWithUser($id, $lockMode)
            : $this->repository->find($id, $lockMode)
        ) ?? throw new ClientNotFoundException();
    }

    /**
     * @return list<ClientDto>
     */
    public function getAll(): array
    {
        $dtos = [];
        foreach ($this->repository->findAllWithUser() as $client) {
            $dtos[] = ClientDto::fromClient($client);
        }

        return $dtos;
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): ClientAlreadyExistsException
    {
        /**
         * @var class-string<ClientAlreadyExistsException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }
}
