<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Organization\Dto\Filter\LocationFilterDto;
use App\Organization\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Location>
 */
final class LocationRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array AUTOCOMPLETE_FIELDS = ['l.id', 'l.name', 'l.address', 'l.closedAt'];
    private const array SEARCH_FIELDS = ['l.name', 'l.address'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Location::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Location $location, bool $flush = true): void
    {
        $this->getEntityManager()->persist($location);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Вызывается только суперадмином в крайних случаях
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Location $location, bool $flush = true): void
    {
        $this->getEntityManager()->remove($location);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /** @param list<int>|null $locationIds */
    private function createOpenListQueryBuilder(?array $locationIds): QueryBuilder
    {
        return $this->createListQueryBuilder($locationIds)
            ->andWhere('l.closedAt IS NULL');
    }

    /** @param list<int>|null $locationIds */
    private function createListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createQueryBuilder('l')
            ->orderBy('l.name', 'ASC')
            ->addOrderBy('l.id', 'ASC');

        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }

        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    /**
     * @param list<int>|null $locationIds
     * @return array<int, string>
     */
    public function findOpenNamesByLocationIds(?array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        $locations = $this->createOpenListQueryBuilder($locationIds)
            ->select('l.id', 'l.name')
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_column($locations, 'name', 'id');
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page, LocationFilterDto $filters): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createListQueryBuilder($locationIds);
        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function applyFilters(QueryBuilder $query, LocationFilterDto $filters): void
    {
        if ($filters->locationId !== null) {
            $query->andWhere('l.id = :locationId')
                ->setParameter('locationId', $filters->locationId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'l.closedAt IS NULL' : 'l.closedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort($query, $filters->sort, LocationFilterDto::SORT_FIELDS);
    }

    /** @return list<array{id: int, name: string, address: ?string, closedAt: ?\DateTimeImmutable}> */
    public function findForAutocomplete(
        AutocompleteQueryDto $criteria,
        ?array $locationIds,
        bool $includeInactive,
    ): array {
        $query = $this->createAutocompleteQueryBuilder($locationIds, $includeInactive);
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array{id: int, name: string, address: ?string, closedAt: ?\DateTimeImmutable}|null */
    public function findForAutocompleteById(int $id, ?array $locationIds, bool $includeInactive): ?array
    {
        return $this->createAutocompleteQueryBuilder($locationIds, $includeInactive)
            ->andWhere('l.id = :id')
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
