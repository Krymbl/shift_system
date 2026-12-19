<?php

declare(strict_types=1);

namespace App\Customer\Repository;

use App\Customer\Entity\Client;
use App\WorkOrder\Entity\WorkObject;
use App\WorkOrder\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Client>
 */
final class ClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Client $client, bool $flush = true): void
    {
        $this->getEntityManager()->persist($client);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Client $client, bool $flush = true): void
    {
        $this->getEntityManager()->remove($client);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByIdWithUser(int $id, ?LockMode $lockMode = null): ?Client
    {
        $query = $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->where('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getOneOrNullResult();
    }

    /**
     * @return list<Client>
     */
    public function findAllWithUser(): array
    {
        return $this->createListQueryBuilder()
            ->getQuery()
            ->getResult();
    }

    public function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->addOrderBy('c.id', 'ASC');
    }

    /** @param list<int>|null $locationIds */
    public function createWorkObjectOwnerQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createListQueryBuilder();
        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }
        if ($locationIds !== null) {
            $orders = $this->getEntityManager()->createQueryBuilder()
                ->select('wo.id')
                ->from(WorkOrder::class, 'wo')
                ->where('wo.client = c')
                ->andWhere('wo.location IN (:locationIds)');

            $query->andWhere($query->expr()->exists($orders->getDQL()))
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    public function hasRelatedData(Client $client): bool
    {
        return $this->createQueryBuilder('c')
            ->select('c.id')
            ->where('c.id = :id')
            ->andWhere(
                'EXISTS (SELECT wo.id FROM ' . WorkOrder::class . ' wo WHERE wo.client = c)
                OR EXISTS (SELECT wob.id FROM ' . WorkObject::class . ' wob WHERE wob.client = c)'
            )
            ->setParameter('id', $client->getId())
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     * @throws UniqueConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
