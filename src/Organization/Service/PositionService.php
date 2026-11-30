<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Organization\Dto\PositionSaveDto;
use App\Organization\Entity\Position;
use App\Organization\Exception\Position\PositionAlreadyArchivedException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionHasRelatedDataException;
use App\Organization\Exception\Position\PositionNameAlreadyTakenException;
use App\Organization\Exception\Position\PositionNotArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Repository\PositionRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;

final readonly class PositionService
{

    private const array UNIQUE_EXCEPTIONS = [
        'position_name_lower_uniq' => PositionNameAlreadyTakenException::class,
    ];

    public function __construct(
        private PositionRepository $positionRepository
    ) {
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws PositionNameAlreadyTakenException
     */
    public function create(PositionSaveDto $dto): Position
    {
        try {
            $position = new Position($dto->name);
            $this->positionRepository->save($position);

            return $position;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws PositionArchivedException
     * @throws PositionNameAlreadyTakenException
     */
    public function update(Position $position, PositionSaveDto $dto): void
    {
        $this->ensureActive($position);

        try {
            $position->setName($dto->name);
            $this->positionRepository->save($position);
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
            $this->positionRepository->remove($this->getById($id));
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new PositionHasRelatedDataException($e);
        }
    }

    /**
     * @throws PositionAlreadyArchivedException
     * @throws PositionNotFoundException
     * todo только isArchived().    Отказать, если по должности есть хотя бы одно назначение с endedAt === null как напишу EmployeeAsService
     */
    public function archive(int $id): void
    {
        $position = $this->getById($id);

        if ($position->isArchived()) throw new PositionAlreadyArchivedException();

        $position->setArchivedAt(new \DateTimeImmutable());
        $this->positionRepository->save($position);
    }

    /**
     * @throws PositionNotArchivedException
     * @throws PositionNotFoundException
     */
    public function unarchive(int $id): void
    {
        $position = $this->getById($id);

        if (!$position->isArchived()) throw new PositionNotArchivedException();

        $position->setArchivedAt(null);
        $this->positionRepository->save($position);
    }

    /**
     * @throws PositionNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): Position
    {
        $position = $this->positionRepository->find($id, $lockMode);

        if (null === $position) {
            throw new PositionNotFoundException();
        }

        return $position;
    }

    /**
     * @return list<Position>
     */
    public function getAll(): array
    {
        return $this->positionRepository->findAll();
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): PositionNameAlreadyTakenException
    {
        /**
         * @var class-string<PositionNameAlreadyTakenException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }

    /**
     * @throws PositionArchivedException
     */
    public function ensureActive(Position $position): void
    {
        if ($position->isArchived()) throw new PositionArchivedException();
    }
}
