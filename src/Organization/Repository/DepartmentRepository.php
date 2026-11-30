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
                ->setHint(Query::HINT_REFRESH, true); //обновить поля объектов значениями из результата запроса
        }

        return $query->getOneOrNullResult();
    }

    /**
     * С жадной подгрузкой Location
     * @return list<Department>
     */
    public function findAllWithLocation(): array
    {
        return $this->createQueryBuilder('d')
            ->innerJoin('d.location', 'l')
            ->addSelect('l')
            ->addOrderBy('d.name', 'ASC')
            ->orderBy('l.name', 'ASC')
            ->addOrderBy('d.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
