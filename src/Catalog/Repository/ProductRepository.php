<?php

declare(strict_types=1);

namespace App\Catalog\Repository;

use App\Catalog\Dto\Filter\ProductFilterDto;
use App\Catalog\Entity\Product;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\WorkOrder\Entity\WorkOrderProduct;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
final class ProductRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array SEARCH_FIELDS = ['p.name', 'p.article'];
    private const array AUTOCOMPLETE_FIELDS = ['p.id', 'p.name', 'p.article', 'p.unit', 'p.price'];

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
    public function findPage(int $page, ProductFilterDto $filters): WindowPage
    {
        $query = $this->createQueryBuilder('p')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC');

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function applyFilters(QueryBuilder $query, ProductFilterDto $filters): void
    {
        if ($filters->productId !== null) {
            $query->andWhere('p.id = :productId')
                ->setParameter('productId', $filters->productId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'p.archivedAt IS NULL' : 'p.archivedAt IS NOT NULL');
        }

        if ($filters->unit !== null) {
            $query->andWhere('p.unit = :unit')
                ->setParameter('unit', $filters->unit);
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort($query, $filters->sort, ProductFilterDto::SORT_FIELDS);
    }

    private function createAutocompleteQueryBuilder(bool $includeInactive): QueryBuilder
    {
        $query = $this->createQueryBuilder('p')->orderBy('p.name')->addOrderBy('p.id');
        if (!$includeInactive) {
            $query->andWhere('p.archivedAt IS NULL');
        }

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }

    public function findForAutocompleteById(int $id, bool $includeInactive): ?array
    {
        return $this->createAutocompleteQueryBuilder($includeInactive)
            ->andWhere('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, bool $includeInactive): array
    {
        $query = $this->createAutocompleteQueryBuilder($includeInactive);
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }
}
