<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Trait\PaginationTrait;
use App\Organization\Entity\Position;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Position>
 */
final class PositionRepository extends ServiceEntityRepository
{
    use PaginationTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Position::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Position $position, bool $flush = true): void
    {
        $this->getEntityManager()->persist($position);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Position $position, bool $flush = true): void
    {
        $this->getEntityManager()->remove($position);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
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

    public function createActiveListQueryBuilder(?Position $currentPosition = null): QueryBuilder
    {
        $query = $this->createQueryBuilder('p')
            ->where('p.archivedAt IS NULL')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC');

        if ($currentPosition?->isArchived()) {
            $query->orWhere('p.id = :currentId')
                ->setParameter('currentId', $currentPosition->getId());
        }

        return $query;
    }

    public function findPage(int $page): WindowPage
    {
        $query = $this->createQueryBuilder('p')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC');

        return $this->paginate($query, $page);
    }
}
