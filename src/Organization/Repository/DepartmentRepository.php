<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Organization\Dto\Filter\DepartmentFilterDto;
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
    use RepositoryQueryTrait;

    private const array AUTOCOMPLETE_FIELDS = ['d.id', 'd.name', 'l.name AS locationName', 'd.closedAt'];
    private const array SEARCH_FIELDS = ['d.name', 'l.name'];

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

        $this->applyLock($query, $lockMode);

        return $query->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page, DepartmentFilterDto $filters): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createListQueryBuilder($locationIds);

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function createListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createQueryBuilder('d')
            ->innerJoin('d.location', 'l')
            ->addSelect('l')
            ->orderBy('d.name', 'ASC')
            ->addOrderBy('l.name', 'ASC')
            ->addOrderBy('d.id', 'ASC');

        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }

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

        $this->applyLock($query, $lockMode);

        return $query->getResult();
    }

    /** @param list<int>|null $locationIds */
    private function createOpenListQueryBuilder(?array $locationIds): QueryBuilder
    {
        return $this->createListQueryBuilder($locationIds)
            ->andWhere('d.closedAt IS NULL')
            ->andWhere('l.closedAt IS NULL');
    }

    private function applyFilters(QueryBuilder $query, DepartmentFilterDto $filters): void
    {
        if ($filters->locationId !== null) {
            $query->andWhere('d.location = :locationId')
                ->setParameter('locationId', $filters->locationId);
        }

        if ($filters->departmentId !== null) {
            $query->andWhere('d.id = :departmentId')
                ->setParameter('departmentId', $filters->departmentId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'd.closedAt IS NULL' : 'd.closedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort($query, $filters->sort, DepartmentFilterDto::SORT_FIELDS);
    }

    /** @return list<array{id: int, name: string, locationName: string, closedAt: ?\DateTimeImmutable}> */
    public function findForAutocomplete(
        AutocompleteQueryDto $criteria,
        ?array $locationIds,
        bool $includeInactive,
    ): array {
        $query = $this->createAutocompleteQueryBuilder($locationIds, $includeInactive);
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array{id: int, name: string, locationName: string, closedAt: ?\DateTimeImmutable}|null */
    public function findForAutocompleteById(int $id, ?array $locationIds, bool $includeInactive): ?array
    {
        return $this->createAutocompleteQueryBuilder($locationIds, $includeInactive)
            ->andWhere('d.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createAutocompleteQueryBuilder(?array $locationIds, bool $includeInactive): QueryBuilder
    {
        $query = $includeInactive
            ? $this->createListQueryBuilder($locationIds)
            : $this->createOpenListQueryBuilder($locationIds);

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }
}
