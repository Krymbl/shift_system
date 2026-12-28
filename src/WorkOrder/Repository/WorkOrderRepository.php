<?php

declare(strict_types=1);

namespace App\WorkOrder\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Customer\Entity\Client;
use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Entity\WorkObject;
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
                ->leftJoin('wo.workObject', 'wob')
                ->addSelect('wob')
                ->andWhere('c.user = :user')
                ->setParameter('user', $user);
        } else {
            $query->leftJoin('wo.client', 'c')
                ->leftJoin('c.user', 'u')
                ->leftJoin('wo.workObject', 'wob')
                ->join('wo.createdBy', 'creator')
                ->leftJoin('wo.closedBy', 'closer')
                ->addSelect('c', 'u', 'wob', 'creator', 'closer');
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

        $query = $this->createListQueryBuilder($locationIds)
            ->leftJoin('wo.client', 'c')
            ->leftJoin('c.user', 'u')
            ->leftJoin('wo.workObject', 'obj')
            ->addSelect('c', 'u', 'obj');
        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function createUserQueryBuilder(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('wo')
            ->join('wo.client', 'c')
            ->join('wo.location', 'l')
            ->addSelect('l')
            ->where('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('wo.id', 'DESC');
    }

    public function hasOrdersByUser(User $user): bool
    {
        return $this->createUserQueryBuilder($user)
            ->select('wo.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /** @return list<WorkOrder> */
    public function findOpenByUser(User $user): array
    {
        return $this->createUserQueryBuilder($user)
            ->leftJoin('wo.workObject', 'wob')
            ->addSelect('wob')
            ->andWhere('wo.status = :status')
            ->setParameter('status', WorkOrderStatus::OPEN)
            ->getQuery()
            ->getResult();
    }

    public function findPageByUser(
        User $user,
        int $page,
        WorkOrderFilterDto $filters,
        ?WorkObject $object = null,
    ): WindowPage {
        $query = $this->createUserQueryBuilder($user)
            ->leftJoin('wo.workObject', 'obj')
            ->addSelect('obj');
        if ($object !== null) {
            $query->andWhere('wo.workObject = :object')
                ->setParameter('object', $object);
        }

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
    public function findOpenById(int $id, ?array $locationIds): ?WorkOrder
    {
        return $this->createOpenListQueryBuilder($locationIds)
            ->andWhere('wo.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    private function createOpenListQueryBuilder(?array $locationIds): QueryBuilder
    {
        return $this->createListQueryBuilder($locationIds)
            ->andWhere('wo.status = :status')
            ->setParameter('status', WorkOrderStatus::OPEN);
    }

    /** @param list<int>|null $locationIds */
    private function createListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createQueryBuilder('wo')
            ->join('wo.location', 'l')
            ->addSelect('l')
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

    private function applyFilters(QueryBuilder $query, WorkOrderFilterDto $filters): void
    {
        if ($filters->locationId !== null) {
            $query->andWhere('wo.location = :locationId')
                ->setParameter('locationId', $filters->locationId);
        }

        if ($filters->workObjectId !== null) {
            $query->andWhere('wo.workObject = :workObjectId')
                ->setParameter('workObjectId', $filters->workObjectId);
        }

        if ($filters->clientId !== null) {
            $query->andWhere('wo.client = :clientId')
                ->setParameter('clientId', $filters->clientId);
        }

        if ($filters->status !== null) {
            $query->andWhere('wo.status = :status')
                ->setParameter('status', $filters->status);
        }

        $this->applySearch($query, $filters->search, ['l.name'], searchById: true);
        $this->applySort($query, $filters->sort, WorkOrderFilterDto::SORT_FIELDS);
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, ?array $locationIds): array
    {
        $query = $this->createAutocompleteQueryBuilder($locationIds);
        $this->applySearch(
            $query,
            $criteria->search,
            ['l.name', 'u.lastName', 'u.firstName', 'u.patronymic'],
            searchById: true,
        );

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
            ->leftJoin('wo.client', 'c')
            ->leftJoin('c.user', 'u');

        return $query->select(...self::AUTOCOMPLETE_FIELDS);
    }

    /**
     * @param list<int>|null $locationIds
     * @return list<WorkOrder>
     */
    public function findRecentBySubject(Client|WorkObject $subject, ?array $locationIds, bool $open, int $limit): array
    {
        if ($locationIds === []) {
            return [];
        }

        return $this->createListQueryBuilder($locationIds)
            ->andWhere($open ? 'wo.status = :status' : 'wo.status <> :status')
            ->setParameter('status', WorkOrderStatus::OPEN)
            ->andWhere($subject instanceof Client ? 'wo.client = :subject' : 'wo.workObject = :subject')
            ->setParameter('subject', $subject)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return array<int, int> */
    public function countOpenByLocation(): array
    {
        $rows = $this->createQueryBuilder('wo')
            ->select('IDENTITY(wo.location) AS locationId', 'COUNT(wo.id) AS orderCount')
            ->where('wo.status = :status')
            ->setParameter('status', WorkOrderStatus::OPEN)
            ->groupBy('wo.location')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'orderCount', 'locationId');
    }
}
