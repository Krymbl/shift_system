<?php

declare(strict_types=1);

namespace App\Catalog\Repository;

use App\Catalog\Entity\Product;
use App\WorkOrder\Entity\WorkOrderProduct;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
final class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Product $product, bool $flush = true): void
    {
        $this->getEntityManager()->persist($product);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Product $product, bool $flush = true): void
    {
        $this->getEntityManager()->remove($product);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /** @return list<Product> */
    public function findAll(): array
    {
        return $this->findBy([], [
            'name' => 'ASC',
            'id' => 'ASC',
        ]);
    }

    public function isUsedInWorkOrders(Product $product): bool
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('wop.id')
            ->from(WorkOrderProduct::class, 'wop')
            ->where('wop.product = :product')
            ->setParameter('product', $product)
            ->setMaxResults(1)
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

    public function createActiveListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->where('p.archivedAt IS NULL')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC');
    }
}
