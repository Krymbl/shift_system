<?php

declare(strict_types=1);

namespace App\Customer\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Customer\Dto\Filter\ClientFilterDto;
use App\Customer\Entity\Client;
use App\WorkOrder\Entity\WorkObject;
use App\WorkOrder\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Client>
 */
final class ClientRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array SORT_ALIASES = [
        'lastName' => 'u',
        'firstName' => 'u',
    ];
    private const array SEARCH_FIELDS = ['u.lastName', 'u.firstName', 'u.patronymic'];
    private const array AUTOCOMPLETE_FIELDS = ['c.id', 'u.lastName', 'u.firstName', 'u.patronymic'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Client $client, bool $flush = true): void
    {
        $this->getEntityManager()->persist($client);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Client $client, bool $flush = true): void
    {
        $this->getEntityManager()->remove($client);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByIdWithUser(int $id, ?LockMode $lockMode = null): ?Client
    {
        $query = $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->where('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getOneOrNullResult();
    }

    private function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->addSelect('u')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->addOrderBy('c.id', 'ASC');
    }

    public function hasRelatedData(Client $client): bool
    {
        $entityManager = $this->getEntityManager();
        $orders = $entityManager->createQueryBuilder()
            ->select('wo.id')
            ->from(WorkOrder::class, 'wo')
            ->where('wo.client = c');
        $objects = $entityManager->createQueryBuilder()
            ->select('wob.id')
            ->from(WorkObject::class, 'wob')
            ->where('wob.client = c');

        $query = $this->createQueryBuilder('c');
        $expr = $query->expr();

        return $query->select('c.id')
            ->where('c.id = :id')
            ->andWhere($expr->orX(
                $expr->exists($orders),
                $expr->exists($objects),
            ))
            ->setParameter('id', $client->getId())
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    public function findPage(int $page, ClientFilterDto $filters): WindowPage
    {
        $query = $this->createListQueryBuilder();

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function applyFilters(QueryBuilder $query, ClientFilterDto $filters): void
    {
        if ($filters->clientId !== null) {
            $query->andWhere('c.id = :clientId')
                ->setParameter('clientId', $filters->clientId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'u.deactivatedAt IS NULL' : 'u.deactivatedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort(
            $query,
            $filters->sort,
            ClientFilterDto::SORT_FIELDS,
            self::SORT_ALIASES,
        );
    }

    private function createAutocompleteQueryBuilder(): QueryBuilder
    {
        $query = $this->createListQueryBuilder();

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }

    public function findForAutocompleteById(int $id): ?array
    {
        return $this->createAutocompleteQueryBuilder()
            ->andWhere('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria): array
    {
        $query = $this->createAutocompleteQueryBuilder();
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }

    /**
     * @param list<Client> $clients
     * @return array<int, int>
     */
    public function countActiveObjectsByClient(array $clients): array
    {
        if ($clients === []) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(o.client) AS clientId', 'COUNT(o.id) AS objectCount')
            ->from(WorkObject::class, 'o')
            ->where('o.client IN (:clients)')
            ->andWhere('o.archivedAt IS NULL')
            ->setParameter('clients', $clients)
            ->groupBy('o.client')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'objectCount', 'clientId');
    }
}
