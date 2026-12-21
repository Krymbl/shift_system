<?php

declare(strict_types=1);

namespace App\Catalog\Repository;

use App\Catalog\Entity\ServiceType;
use App\Common\Trait\PaginationTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceType>
 */
final class ServiceTypeRepository extends ServiceEntityRepository
{
    use PaginationTrait;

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

    /** @return array<int, string> */
    public function findActiveNamesById(): array
    {
        $rows = $this->createQueryBuilder('st')
            ->select('st.id', 'st.name')
            ->where('st.archivedAt IS NULL')
            ->orderBy('st.name', 'ASC')
            ->addOrderBy('st.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'name', 'id');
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

    //todo добавить фильтрацию
    public function findPage(int $page): WindowPage
    {
        $query = $this->createQueryBuilder('st')
            ->orderBy('st.name', 'ASC')
            ->addOrderBy('st.id', 'ASC');

        return $this->paginate($query, $page);
    }
}
