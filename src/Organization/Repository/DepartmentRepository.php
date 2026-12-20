<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Organization\Entity\Department;
use App\Organization\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Department>
 */
final class DepartmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Department::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Department $department, bool $flush = true): void
    {
        $this->getEntityManager()->persist($department);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Department $department, bool $flush = true): void
    {
        $this->getEntityManager()->remove($department);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * С жадной подгрузкой Location
     */
    public function findByIdWithLocation(int $id, ?LockMode $lockMode = null): ?Department
    {
        $query = $this->createQueryBuilder('d')
            ->innerJoin('d.location', 'l')
            ->addSelect('l')
            ->where('d.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getOneOrNullResult();
    }

    /**
     * @param list<int>|null $locationIds null — все точки, [] — ни одной
     * @return list<Department>
     */
    public function findAllByLocationIds(?array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        return $this->createListQueryBuilder($locationIds)
            ->getQuery()
            ->getResult();
    }

    public function createListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createQueryBuilder('d')
            ->innerJoin('d.location', 'l')
            ->addSelect('l')
            ->orderBy('d.name', 'ASC')
            ->addOrderBy('l.name', 'ASC')
            ->addOrderBy('d.id', 'ASC');

        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    /** @return list<Department> */
    public function findOpenByLocation(Location $location, ?LockMode $lockMode = null): array
    {
        $query = $this->createQueryBuilder('d')
            ->where('d.location = :location')
            ->andWhere('d.closedAt IS NULL')
            ->setParameter('location', $location)
            ->orderBy('d.id', 'ASC')
            ->getQuery();

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getResult();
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

    /** @param list<int>|null $locationIds */
    public function createOpenListQueryBuilder(?array $locationIds): QueryBuilder
    {
        return $this->createListQueryBuilder($locationIds)
            ->andWhere('d.closedAt IS NULL')
            ->andWhere('l.closedAt IS NULL');
    }
}
