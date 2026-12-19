<?php

declare(strict_types=1);

namespace App\Catalog\Repository;

use App\Catalog\Entity\ServiceType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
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

    public function findByIdWithRelations(int $id): ?ServiceType
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.serviceChecklistItems', 'sci')
            ->leftJoin('st.requiredPosition', 'p')
            ->addSelect('sci', 'p')
            ->where('st.id = :id')
            ->addOrderBy('sci.position')
            ->addOrderBy('sci.id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /** @return list<ServiceType> */
    public function findAll(): array
    {
        return $this->findBy([], [
            'name' => 'ASC',
            'id' => 'ASC',
        ]);
    }

    /**
     * @return list<ServiceType>
     */
    public function findAllWithChecklistItems(): array
    {
        return $this->createListWithChecklistItemsQueryBuilder()
            ->getQuery()
            ->getResult();
    }

    public function createActiveListQueryBuilder(): QueryBuilder
    {
        return $this->createListWithChecklistItemsQueryBuilder()
            ->andWhere('st.archivedAt IS NULL');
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

    private function createListWithChecklistItemsQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.serviceChecklistItems', 'sci')
            ->addSelect('sci')
            ->orderBy('st.name', 'ASC')
            ->addOrderBy('st.id', 'ASC')
            ->addOrderBy('sci.position', 'ASC')
            ->addOrderBy('sci.id', 'ASC');
    }
}
