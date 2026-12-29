<?php

declare(strict_types=1);

namespace App\WorkOrder\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Customer\Exception\ClientNotFoundException;
use App\Customer\Service\ClientService;
use App\Identity\Entity\User;
use App\WorkOrder\Dto\Filter\WorkObjectFilterDto;
use App\WorkOrder\Dto\WorkObjectSaveDto;
use App\WorkOrder\Entity\WorkObject;
use App\WorkOrder\Exception\WorkObject\WorkObjectIdentifierAlreadyTakenException;
use App\WorkOrder\Exception\WorkObject\WorkObjectNotFoundException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Repository\WorkObjectRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;

final readonly class WorkObjectService
{
    private const array UNIQUE_EXCEPTIONS = [
        'work_object_identifier_active_uniq' => WorkObjectIdentifierAlreadyTakenException::class,
    ];

    public function __construct(
        private WorkObjectRepository $repository,
        private EntityManagerInterface $entityManager,
        private ClientService $clientService,
    ) {
    }

    /**
     * @throws ClientNotFoundException
     * @throws WorkObjectIdentifierAlreadyTakenException
     */
    public function create(WorkObjectSaveDto $dto): WorkObject
    {
        return $this->save(null, $dto);
    }

    /**
     * @throws ClientNotFoundException
     * @throws WorkObjectNotFoundException
     * @throws WorkObjectIdentifierAlreadyTakenException
     * @throws WorkOrderConflictException
     */
    public function update(WorkObject $object, WorkObjectSaveDto $dto): void
    {
        $this->save($object, $dto);
    }

    /**
     * @throws ClientNotFoundException
     * @throws WorkObjectNotFoundException
     * @throws WorkObjectIdentifierAlreadyTakenException
     * @throws WorkOrderConflictException
     */
    private function save(?WorkObject $object, WorkObjectSaveDto $dto): WorkObject
    {
        try {
            return $this->entityManager->wrapInTransaction(function () use ($object, $dto): WorkObject {
                $client = $this->clientService->getById($dto->clientId, LockMode::PESSIMISTIC_READ);
                if ($object === null) {
                    $object = new WorkObject($client);
                } else {
                    $object = $this->lockWithCurrentOwner($object);
                    if ($object->isArchived()) {
                        throw new WorkOrderConflictException('Объект архивирован');
                    }
                    $object->setClient($client);
                }

                $object->setIdentifier($dto->identifier);
                $object->setAttributes(array_filter(
                    $dto->attributes,
                    static fn ($value): bool => $value !== null && $value !== '',
                ));
                $this->repository->save($object, false);

                return $object;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws WorkObjectNotFoundException
     * @throws WorkOrderConflictException
     */
    public function archive(WorkObject $object): void
    {
        $this->entityManager->wrapInTransaction(function () use ($object): void {
            $object = $this->lockWithCurrentOwner($object);
            if ($object->isArchived()) {
                throw new WorkOrderConflictException('Объект уже архивирован');
            }
            $object->setArchivedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws WorkObjectNotFoundException
     * @throws WorkObjectIdentifierAlreadyTakenException
     * @throws WorkOrderConflictException
     */
    public function reinstate(WorkObject $object): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($object): void {
                $object = $this->lockWithCurrentOwner($object);
                if (!$object->isArchived()) {
                    throw new WorkOrderConflictException('Объект не архивирован');
                }
                $object->setArchivedAt(null);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws WorkObjectNotFoundException
     * @throws WorkOrderConflictException
     */
    public function delete(WorkObject $object): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($object): void {
                $locked = $this->lockWithCurrentOwner($object);
                $this->repository->remove($locked, false);
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new WorkOrderConflictException('У объекта есть заказы. Его можно архивировать', $e);
        }
    }

    /**
     * @throws WorkObjectNotFoundException
     * @throws WorkOrderConflictException
     */
    private function lockWithCurrentOwner(WorkObject $object): WorkObject
    {
        $ownerId = $object->getClient()->getId();
        $locked = $this->getById($object->getId(), LockMode::PESSIMISTIC_WRITE);
        if ($locked->getClient()->getId() !== $ownerId) {
            throw new WorkOrderConflictException('Владелец объекта изменился. Обновите страницу');
        }

        return $locked;
    }

    /** @throws WorkObjectNotFoundException */
    public function getById(int $id, ?LockMode $lockMode = null): WorkObject
    {
        return $this->repository->find($id, $lockMode) ?? throw new WorkObjectNotFoundException();
    }

    /** @return list<WorkObject> */
    public function getActiveByUser(User $user): array
    {
        return $this->repository->findActiveByUser($user);
    }

    /** @throws WorkObjectNotFoundException */
    public function getByIdForUser(int $id, User $user): WorkObject
    {
        return $this->repository->findByIdForUser($id, $user) ?? throw new WorkObjectNotFoundException();
    }

    public function getPage(int $page, WorkObjectFilterDto $filters): WindowPage
    {
        return $this->repository->findPage($page, $filters);
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): WorkObjectIdentifierAlreadyTakenException {
        /** @var WorkObjectIdentifierAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
