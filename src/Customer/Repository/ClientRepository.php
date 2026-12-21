<?php

declare(strict_types=1);

namespace App\Customer\Repository;

use App\Common\Doctrine\QueryLock;
use App\Common\Trait\PaginationTrait;
use App\Customer\Entity\Client;
use App\WorkOrder\Entity\WorkObject;
use App\WorkOrder\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Client>
 */
final class ClientRepository extends ServiceEntityRepository
{
    use PaginationTrait;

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

        QueryLock::apply($query, $lockMode);

        return $query->getOneOrNullResult();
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

            $query->andWhere($query->expr()->exists($orders))
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    public function hasRelatedData(Client $client): bool
    {
        $entityManager = $this->getEntityManager();
        $orders = $entityManager->createQueryBuilder()
            ->select('wo.id')
            ->from(WorkOrder::class, 'wo')
            ->where('wo.client = c');
        $objects = $entityManager->createQueryBuilder()
            ->select('wob.id')
            ->from(WorkObject::class, 'wob')
            ->where('wob.client = c');

        $query = $this->createQueryBuilder('c');
        $expr = $query->expr();

        return $query->select('c.id')
            ->where('c.id = :id')
            ->andWhere($expr->orX(
                $expr->exists($orders),
                $expr->exists($objects),
            ))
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

    public function findPage(int $page): WindowPage
    {
        $query = $this->createListQueryBuilder();

        return $this->paginate($query, $page);
    }
}
