<?php

declare(strict_types=1);

namespace App\Organization\Service;

use App\Organization\Dto\LocationSaveDto;
use App\Organization\Entity\Location;
use App\Organization\Exception\Location\LocationAlreadyClosedException;
use App\Organization\Exception\Location\LocationAlreadyOpenException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationHasRelatedDataException;
use App\Organization\Exception\Location\LocationNameAlreadyTakenException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Repository\LocationRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class LocationService
{
    private const array UNIQUE_EXCEPTIONS = [
        'location_name_lower_uniq' => LocationNameAlreadyTakenException::class,
    ];

    public function __construct(
        private LocationRepository $locationRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws LocationNameAlreadyTakenException
     */
    public function create(LocationSaveDto $dto): Location
    {
        try {
            $location = new Location(
                name: $dto->name,
                address: $dto->address,
                phone: $dto->phone,
            );

            $this->locationRepository->save($location);

            return $location;
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws LocationNameAlreadyTakenException
     * @throws LocationClosedException
     */
    public function update(Location $location, LocationSaveDto $dto): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($location, $dto): void {
                $location = $this->getById($location->getId(), LockMode::PESSIMISTIC_WRITE);
                $this->ensureOpen($location);

                $location->setName($dto->name);
                $location->setAddress($dto->address);
                $location->setPhone($dto->phone);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws LocationHasRelatedDataException
     * @throws LocationNotFoundException
     */
    public function delete(int $id): void
    {
        try {
            $this->locationRepository->remove($this->getById($id));
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new LocationHasRelatedDataException($e);
        }
    }

    /**
     * @throws LocationAlreadyClosedException
     * @throws LocationNotFoundException
     * todo Проверить открытые смены, незавершённые задачи и открытые заказ-наряды. Учесть дату закрытия и последующие операции. Закрыть отделы и завершить назначения одной транзакцией. Сейчас точка может оказаться закрытой с действующими отделами. Как допишу Сервисы
     */
    public function close(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $location = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if ($location->isClosed()) {
                throw new LocationAlreadyClosedException();
            }

            $location->setClosedAt(new \DateTimeImmutable());
        });
    }

    /**
     * @throws LocationAlreadyOpenException
     * @throws LocationNotFoundException
     */
    public function reopen(int $id): void
    {
        $this->entityManager->wrapInTransaction(function () use ($id): void {
            $location = $this->getById($id, LockMode::PESSIMISTIC_WRITE);

            if (!$location->isClosed()) {
                throw new LocationAlreadyOpenException();
            }

            $location->setClosedAt(null);
        });
    }

    /**
     * @throws LocationNotFoundException
     */
    public function getById(int $id, ?LockMode $lockMode = null): Location
    {
        $location = $this->locationRepository->find($id, $lockMode);

        if ($location === null) {
            throw new LocationNotFoundException();
        }

        return $location;
    }

    /**
     * @return list<Location>
     */
    public function getAll(): array
    {
        return $this->locationRepository->findAll();
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    public function mapUniqueViolation(UniqueConstraintViolationException $e): LocationNameAlreadyTakenException
    {
        /**
         * @var class-string<LocationNameAlreadyTakenException> $exceptionClass
         */
        foreach (self::UNIQUE_EXCEPTIONS as $indexName => $exceptionClass) {
            if (str_contains($e->getMessage(), $indexName)) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }

    /**
     * @throws LocationClosedException
     */
    public function ensureOpen(Location $location): void
    {
        if ($location->isClosed()) {
            throw new LocationClosedException();
        }
    }
}
