<?php

declare(strict_types=1);

namespace App\WorkOrder\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Enum\WorkOrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WorkOrder>
 */
final class WorkOrderRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array AUTOCOMPLETE_FIELDS = ['wo.id', 'l.name AS locationName', 'u.lastName', 'u.firstName', 'u.patronymic'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkOrder::class);
    }

    public function save(WorkOrder $workOrder, bool $flush = true): void
    {
        $this->getEntityManager()->persist($workOrder);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByIdWithRelations(int $id, ?User $user = null): ?WorkOrder
    {
        $query = $this->createQueryBuilder('wo')
            ->innerJoin('wo.location', 'l')
            ->addSelect('l')
            ->where('wo.id = :id')
            ->setParameter('id', $id);

        if ($user !== null) {
            $query->innerJoin('wo.client', 'c')
                ->andWhere('c.user = :user')
                ->setParameter('user', $user);
        }

        return $query->getQuery()
            ->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page, WorkOrderFilterDto $filters): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createQueryBuilder('wo')
            ->leftJoin('wo.location', 'l')
            ->addSelect('l')
            ->orderBy('wo.id', 'DESC');
        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    public function findPageByUser(User $user, int $page, WorkOrderFilterDto $filters): WindowPage
    {
        $query = $this->createQueryBuilder('wo')
            ->join('wo.client', 'c')
            ->join('wo.location', 'l')
            ->addSelect('l')
            ->where('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('wo.id', 'DESC');

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    public function hasUnfinishedAtLocation(Location $location): bool
    {
        return $this->createQueryBuilder('wo')
            ->select('wo.id')
            ->where('wo.location = :location')
            ->andWhere('wo.status = :status')
            ->setParameter('status', WorkOrderStatus::OPEN)
            ->setParameter('location', $location)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /** @param list<int>|null $locationIds */
    private function createOpenListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createQueryBuilder('wo')
            ->where('wo.status = :status')
            ->setParameter('status', WorkOrderStatus::OPEN)
            ->orderBy('wo.id', 'DESC');

        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }

        if ($locationIds !== null) {
            $query->andWhere('wo.location IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    /** @param list<string> $fields */
    private function applyWorkOrderSearch(QueryBuilder $query, ?string $search, array $fields): void
    {
        if ($search !== null && ctype_digit($search)) {
            $query->andWhere('wo.id = :searchId')
                ->setParameter('searchId', (int) $search);

            return;
        }

        $this->applySearch($query, $search, $fields);
    }

    private function applyFilters(QueryBuilder $query, WorkOrderFilterDto $filters): void
    {
        if ($filters->clientId !== null) {
            $query->andWhere('wo.client = :clientId')
                ->setParameter('clientId', $filters->clientId);
        }

        if ($filters->status !== null) {
            $query->andWhere('wo.status = :status')
                ->setParameter('status', $filters->status);
        }

        $this->applyWorkOrderSearch($query, $filters->search, ['l.name']);
        $this->applySort($query, $filters->sort, WorkOrderFilterDto::SORT_FIELDS);
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, ?array $locationIds): array
    {
        $query = $this->createAutocompleteQueryBuilder($locationIds);
        $this->applyWorkOrderSearch($query, $criteria->search, ['l.name', 'u.lastName', 'u.firstName', 'u.patronymic']);

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array<string, mixed>|null */
    public function findForAutocompleteById(int $id, ?array $locationIds): ?array
    {
        return $this->createAutocompleteQueryBuilder($locationIds)
            ->andWhere('wo.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createAutocompleteQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createOpenListQueryBuilder($locationIds)
            ->join('wo.location', 'l')
            ->leftJoin('wo.client', 'c')
            ->leftJoin('c.user', 'u');

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }
}
