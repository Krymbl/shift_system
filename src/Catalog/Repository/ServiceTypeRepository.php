<?php

declare(strict_types=1);

namespace App\Catalog\Repository;

use App\Catalog\Dto\Filter\ServiceTypeFilterDto;
use App\Catalog\Entity\ServiceType;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceType>
 */
final class ServiceTypeRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array SEARCH_FIELDS = ['st.name', 'st.description'];
    private const array AUTOCOMPLETE_FIELDS = ['st.id', 'st.name'];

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

    public function findPage(int $page, ServiceTypeFilterDto $filters): WindowPage
    {
        $query = $this->createQueryBuilder('st')
            ->leftJoin('st.requiredPosition', 'p')
            ->addSelect('p')
            ->orderBy('st.name', 'ASC')
            ->addOrderBy('st.id', 'ASC');

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function applyFilters(QueryBuilder $query, ServiceTypeFilterDto $filters): void
    {
        if ($filters->serviceTypeId !== null) {
            $query->andWhere('st.id = :serviceTypeId')
                ->setParameter('serviceTypeId', $filters->serviceTypeId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'st.archivedAt IS NULL' : 'st.archivedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort($query, $filters->sort, ServiceTypeFilterDto::SORT_FIELDS);
    }

    private function createAutocompleteQueryBuilder(bool $includeInactive): QueryBuilder
    {
        $query = $this->createQueryBuilder('st')->orderBy('st.name')->addOrderBy('st.id');
        if (!$includeInactive) {
            $query->andWhere('st.archivedAt IS NULL');
        }

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }

    public function findForAutocompleteById(int $id, bool $includeInactive): ?array
    {
        return $this->createAutocompleteQueryBuilder($includeInactive)
            ->andWhere('st.id = :id')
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
