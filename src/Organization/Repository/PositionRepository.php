<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Organization\Dto\Filter\PositionFilterDto;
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
    use RepositoryQueryTrait;

    private const array AUTOCOMPLETE_FIELDS = ['p.id', 'p.name', 'p.archivedAt'];
    private const array SEARCH_FIELDS = ['p.name'];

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

    private function createActiveListQueryBuilder(): QueryBuilder
    {
        return $this->createListQueryBuilder()
            ->andWhere('p.archivedAt IS NULL');
    }

    public function findPage(int $page, PositionFilterDto $filters): WindowPage
    {
        $query = $this->createListQueryBuilder();

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function applyFilters(QueryBuilder $query, PositionFilterDto $filters): void
    {
        if ($filters->positionId !== null) {
            $query->andWhere('p.id = :positionId')
                ->setParameter('positionId', $filters->positionId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'p.archivedAt IS NULL' : 'p.archivedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort($query, $filters->sort, PositionFilterDto::SORT_FIELDS);
    }

    private function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC');
    }

    /** @return list<array{id: int, name: string, archivedAt: ?\DateTimeImmutable}> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, bool $includeInactive): array
    {
        $query = $this->createAutocompleteQueryBuilder($includeInactive);
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array{id: int, name: string, archivedAt: ?\DateTimeImmutable}|null */
    public function findForAutocompleteById(int $id, bool $includeInactive): ?array
    {
        return $this->createAutocompleteQueryBuilder($includeInactive)
            ->andWhere('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createAutocompleteQueryBuilder(bool $includeInactive): QueryBuilder
    {
        $query = $includeInactive
            ? $this->createListQueryBuilder()
            : $this->createActiveListQueryBuilder();

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }
}
