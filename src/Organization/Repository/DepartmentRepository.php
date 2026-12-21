<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Doctrine\QueryLock;
use App\Common\Trait\PaginationTrait;
use App\Organization\Entity\Department;
use App\Organization\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Department>
 */
final class DepartmentRepository extends ServiceEntityRepository
{
    use PaginationTrait;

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

        QueryLock::apply($query, $lockMode);

        return $query->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createListQueryBuilder($locationIds);

        return $this->paginate($query, $page);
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

        QueryLock::apply($query, $lockMode);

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
