<?php

declare(strict_types=1);

namespace App\Catalog\Repository;

use App\Catalog\Entity\ServiceType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceType>
 */
final class ServiceTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceType::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(ServiceType $serviceType, bool $flush = true): void
    {
        $this->getEntityManager()->persist($serviceType);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(ServiceType $serviceType, bool $flush = true): void
    {
        $this->getEntityManager()->remove($serviceType);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByIdWithChecklistItems(int $id, ?LockMode $lockMode = null): ?ServiceType
    {
        $query = $this->createQueryBuilder('s')
            ->leftJoin('s.serviceChecklistItems', 'sci')
            ->addSelect('sci')
            ->where('s.id = :id')
            ->addOrderBy('sci.position')
            ->addOrderBy('sci.id')
            ->setParameter('id', $id)
            ->getQuery();

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getOneOrNullResult();
    }

    /**
     * С жадной подгрузкой
     * @return list<ServiceType>
     */
    public function findAllWithChecklistItems(): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.serviceChecklistItems', 'sci')
            ->addSelect('sci')
            ->orderBy('s.name')
            ->addOrderBy('sci.position')
            ->addOrderBy('sci.id')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult();
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
