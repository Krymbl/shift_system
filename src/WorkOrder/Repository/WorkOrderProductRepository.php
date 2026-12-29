<?php

declare(strict_types=1);

namespace App\WorkOrder\Repository;

use App\Catalog\Entity\Product;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Entity\WorkOrderProduct;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WorkOrderProduct>
 */
final class WorkOrderProductRepository extends ServiceEntityRepository
{
    use RepositoryQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkOrderProduct::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(WorkOrderProduct $workOrderProduct, bool $flush = true): void
    {
        $this->getEntityManager()->persist($workOrderProduct);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(WorkOrderProduct $workOrderProduct, bool $flush = true): void
    {
        $this->getEntityManager()->remove($workOrderProduct);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByWorkOrderAndProduct(WorkOrder $order, Product $product): ?WorkOrderProduct
    {
        return $this->createQueryBuilder('wop')
            ->where('wop.workOrder = :order')
            ->andWhere('wop.product = :product')
            ->setParameter('order', $order)
            ->setParameter('product', $product)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    public function findByIdForWorkOrder(int $id, WorkOrder $order, ?LockMode $lockMode = null): ?WorkOrderProduct
    {
        $query = $this->createQueryBuilder('wop')
            ->where('wop.id = :id')
            ->andWhere('wop.workOrder = :order')
            ->setParameter('id', $id)
            ->setParameter('order', $order)
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getOneOrNullResult();
    }

    /** @param list<WorkOrder> $orders
     * @return list<WorkOrderProduct>
     */
    public function findByWorkOrders(array $orders): array
    {
        if (!$orders) {
            return [];
        }

        return $this->createQueryBuilder('wop')
            ->innerJoin('wop.product', 'p')
            ->addSelect('p')
            ->where('wop.workOrder IN (:orders)')
            ->setParameter('orders', $orders)
            ->orderBy('wop.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $orderIds
     * @return array<int, int>
     */
    public function findTotalsByWorkOrderIds(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $totals = $this->getEntityManager()->getConnection()
            ->createQueryBuilder()
            ->select('wop.work_order_id', 'SUM(ROUND(wop.quantity * wop.unit_price))')
            ->from('work_order_product', 'wop')
            ->where('wop.work_order_id IN (:orderIds)')
            ->setParameter('orderIds', $orderIds, ArrayParameterType::INTEGER)
            ->groupBy('wop.work_order_id')
            ->fetchAllKeyValue();

        return array_map('intval', $totals);
    }
}
