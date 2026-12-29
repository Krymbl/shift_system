<?php

declare(strict_types=1);

namespace App\WorkOrder\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Common\Util\Normalizer;
use App\Identity\Entity\User;
use App\WorkOrder\Dto\Filter\WorkObjectFilterDto;
use App\WorkOrder\Entity\WorkObject;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WorkObject>
 */
final class WorkObjectRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array SEARCH_FIELDS = ['wob.identifier', 'u.lastName', 'u.firstName', 'u.patronymic'];
    private const array AUTOCOMPLETE_FIELDS = [
        'wob.id',
        'c.id AS clientId',
        'wob.identifier',
        'u.lastName',
        'u.firstName',
        'u.patronymic'
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkObject::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(WorkObject $workObject, bool $flush = true): void
    {
        $this->getEntityManager()->persist($workObject);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function remove(WorkObject $workObject, bool $flush = true): void
    {
        $this->getEntityManager()->remove($workObject);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    private function createUserQueryBuilder(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('wob')
            ->join('wob.client', 'c')
            ->where('c.user = :user')
            ->setParameter('user', $user);
    }

    /** @return list<WorkObject> */
    public function findActiveByUser(User $user): array
    {
        return $this->createUserQueryBuilder($user)
            ->andWhere('wob.archivedAt IS NULL')
            ->orderBy('wob.createdAt', 'DESC')
            ->addOrderBy('wob.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByIdForUser(int $id, User $user): ?WorkObject
    {
        return $this->createUserQueryBuilder($user)
            ->andWhere('wob.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('wob')
            ->innerJoin('wob.client', 'c')
            ->addSelect('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->orderBy('wob.id', 'DESC');
    }

    public function findPage(int $page, WorkObjectFilterDto $filters): WindowPage
    {
        $query = $this->createListQueryBuilder();

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function applyObjectSearch(QueryBuilder $query, ?string $search): void
    {
        $identifier = Normalizer::normalizeIdentifier($search);
        if ($search === null || $identifier === null) {
            return;
        }

        $query->andWhere($query->expr()->orX(
            "wob.identifier LIKE :identifier ESCAPE '!'",
            $this->textSearch($query, $search, self::SEARCH_FIELDS),
        ))->setParameter('identifier', '%' . $this->escapeLike($identifier) . '%');
    }

    private function applyFilters(QueryBuilder $query, WorkObjectFilterDto $filters): void
    {
        if ($filters->clientId !== null) {
            $query->andWhere('wob.client = :clientId')
                ->setParameter('clientId', $filters->clientId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'wob.archivedAt IS NULL' : 'wob.archivedAt IS NOT NULL');
        }

        $this->applyObjectSearch($query, $filters->search);
        $this->applySort($query, $filters->sort, WorkObjectFilterDto::SORT_FIELDS);
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, bool $includeInactive): array
    {
        $query = $this->createAutocompleteQueryBuilder($includeInactive);
        $this->applyObjectSearch($query, $criteria->search);

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array<string, mixed>|null */
    public function findForAutocompleteById(int $id, bool $includeInactive): ?array
    {
        return $this->createAutocompleteQueryBuilder($includeInactive)
            ->andWhere('wob.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createAutocompleteQueryBuilder(bool $includeInactive): QueryBuilder
    {
        $query = $this->createListQueryBuilder()->select(...self::AUTOCOMPLETE_FIELDS);

        return $includeInactive ? $query : $query->andWhere('wob.archivedAt IS NULL');
    }
}
