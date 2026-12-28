<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Organization\Dto\Filter\PositionFilterDto;
use App\Organization\Dto\PositionSaveDto;
use App\Organization\Entity\Position;
use App\Organization\Exception\Position\PositionAlreadyArchivedException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionHasActiveAssignmentsException;
use App\Organization\Exception\Position\PositionHasRelatedDataException;
use App\Organization\Exception\Position\PositionNameAlreadyTakenException;
use App\Organization\Exception\Position\PositionNotArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Repository\PositionRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PositionService
{
    private const array UNIQUE_EXCEPTIONS = [
        'position_name_lower_uniq' => PositionNameAlreadyTakenException::class,
    ];

    public function __construct(
        #[Autowire(lazy: true)]
        private EmployeeAssignmentService $employeeAssignmentService,
        private PositionRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @throws PositionNameAlreadyTakenException */
    public function create(PositionSaveDto $dto): Position
    {
        try {
            $position = new Position($dto->name);
            $this->repository->save($position);

            return $position;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws PositionArchivedException
     * @throws PositionNameAlreadyTakenException
     * @throws PositionNotFoundException
     */
    public function update(int $id, PositionSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($id, $dto): void {
                $position = $this->getById($id, LockMode::PESSIMISTIC_WRITE);
                $this->ensureNotArchived($position);

                $position->setName($dto->name);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws PositionHasRelatedDataException
     * @throws PositionNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->repository->remove($this->getById($id));
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new PositionHasRelatedDataException($e);
        }
    }

    /**
     * @throws PositionAlreadyArchivedException
     * @throws PositionNotFoundException
     * @throws PositionHasActiveAssignmentsException
     */
    public function archive(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $position = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if ($position->isArchived()) {
                throw new PositionAlreadyArchivedException();
            }

            if ($this->employeeAssignmentService->hasActiveForPosition($position)) {
                throw new PositionHasActiveAssignmentsException('Завершите действующие назначения на эту должность');
            }
            $position->setArchivedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws PositionNotArchivedException
     * @throws PositionNotFoundException
     */
    public function reinstate(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $position = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$position->isArchived()) {
                throw new PositionNotArchivedException();
            }

            $position->setArchivedAt(null);
        });
    }

    /**
     * @throws PositionNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): Position
    {
        return $this->repository->find($id, $lockMode) ?? throw new PositionNotFoundException();
    }

    public function getPage(int $page, PositionFilterDto $filters): WindowPage
    {
        return $this->repository->findPage($page, $filters);
    }

    /**
     * @param int[] $ids
     * @return array<int, Position>
     * @throws PositionNotFoundException
     * @throws PositionArchivedException
     */
    public function getActiveByIdsForRead(array $ids): array
    {
        /** @var array<Position> $items */
        $items = $this->repository->findByIdsForRead($ids);
        foreach ($ids as $id) {
            $this->ensureNotArchived($items[$id] ?? throw new PositionNotFoundException());
        }

        return $items;
    }

    /**
     * @throws PositionArchivedException
     */
    public function ensureNotArchived(Position $position): void
    {
        if ($position->isArchived()) {
            throw new PositionArchivedException();
        }
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): PositionNameAlreadyTakenException {
        /** @var PositionNameAlreadyTakenException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
