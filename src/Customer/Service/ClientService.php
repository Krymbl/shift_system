<?php

declare(strict_types=1);

namespace App\Customer\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Customer\Dto\ClientDto;
use App\Customer\Dto\ClientLinkDto;
use App\Customer\Dto\ClientSaveDto;
use App\Customer\Dto\Filter\ClientFilterDto;
use App\Customer\Entity\Client;
use App\Customer\Exception\ClientAlreadyExistsException;
use App\Customer\Exception\ClientDeletionNotAllowedException;
use App\Customer\Exception\ClientHasRelatedDataException;
use App\Customer\Exception\ClientLinkNotAllowedException;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Repository\ClientRepository;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Security\UserManagementPolicy;
use App\Identity\Service\UserService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class ClientService
{
    private const array UNIQUE_EXCEPTIONS = [
        'client_user_unique' => ClientAlreadyExistsException::class,
    ];

    public function __construct(
        private ClientRepository $repository,
        private UserService $userService,
        #[Autowire(lazy: true)]
        private UserManagementPolicy $managementPolicy,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws UserPhoneAlreadyTakenException
     * @throws UserEmailAlreadyTakenException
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
     * @throws AccessDeniedException
     * @throws ClientNotFoundException
     * @throws UserDeactivatedException
     * @throws UserPhoneAlreadyTakenException
     */
    public function update(int $id, ClientSaveDto $dto, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id, $dto, $actor): void {
            $client = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
            $client->setNote($dto->note);

            if ($dto->user !== null) {
                $this->userService->update($client->getUser()->getId(), $dto->user, $actor);
            }
        });
    }

    /**
     * @throws ClientAlreadyExistsException
     * @throws ClientLinkNotAllowedException
     * @throws UserNotFoundException
     */
    public function link(ClientLinkDto $dto, int $userId, User $actor): Client
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($dto, $userId, $actor): Client {
                $user = $this->userService->getById($userId, LockMode::PESSIMISTIC_WRITE);
                if (!$this->managementPolicy->canLinkClient($actor, $user)) {
                    throw new ClientLinkNotAllowedException();
                }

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
                $client = $this->getById($id, LockMode::PESSIMISTIC_WRITE, withUser: true);
                $account = $client->getUser();
                if (!$this->managementPolicy->canDeleteProfile($actor, $account)) {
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
    public function getById(int $id, ?LockMode $lockMode = null, bool $withUser = false): Client
    {
        return ($withUser
            ? $this->repository->findByIdWithUser($id, $lockMode)
            : $this->repository->find($id, $lockMode)
        ) ?? throw new ClientNotFoundException();
    }

    public function getPage(int $page, ClientFilterDto $filters): WindowPage
    {
        $result = $this->repository->findPage($page, $filters);
        $counts = $this->repository->countActiveObjectsByClient($result->getItems());
        $clients = [];
        foreach ($result->getItems() as $client) {
            $dto = ClientDto::fromClient($client);
            $dto->activeObjectCount = (int) ($counts[$dto->id] ?? 0);
            $clients[] = $dto;
        }

        return new WindowPage($clients, $result->getTotalCount(), $result->getWindow());
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): ClientAlreadyExistsException {
        /** @var ClientAlreadyExistsException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
