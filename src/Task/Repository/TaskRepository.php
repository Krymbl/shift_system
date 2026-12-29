<?php

declare(strict_types=1);

namespace App\Task\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\Shift\Entity\Shift;
use App\Task\Dto\Filter\TaskFilterDto;
use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use App\Task\Enum\TaskProgress;
use App\Task\Enum\TaskStatus;
use App\WorkOrder\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
final class TaskRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    public const array FINISHED_STATUSES = [TaskStatus::ACCEPTED, TaskStatus::CANCELLED];

    private const array SEARCH_FIELDS = ['t.name', 't.description'];
    private const array AUTOCOMPLETE_FIELDS = ['t.id', 't.name'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Task::class);
    }

    public function save(Task $task, bool $flush = true): void
    {
        $this->getEntityManager()->persist($task);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function remove(Task $task, bool $flush = true): void
    {
        $this->getEntityManager()->remove($task);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @param list<Shift> $shifts
     * @return list<Task> По возрастанию ID для подтверждения закрытия смены
     */
    public function findUnfinishedByShifts(
        array $shifts,
        ?LockMode $lockMode = null,
        bool $withWorkOrder = false,
        ?int $limit = null,
    ): array {
        if ($shifts === []) {
            return [];
        }

        $query = $this->createQueryBuilder('t')
            ->where('t.shift IN (:shifts)')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('shifts', $shifts)
            ->setParameter('statuses', [
                TaskStatus::ASSIGNED,
                TaskStatus::IN_PROGRESS,
                TaskStatus::SUBMITTED,
            ])
            ->orderBy('t.id', 'ASC')
            ->setMaxResults($limit);

        if ($withWorkOrder) {
            $this->orderByLatestTransition($query, TaskStatus::ASSIGNED);
            $query->leftJoin('t.workOrder', 'wo')
                ->leftJoin('wo.workObject', 'obj')
                ->addSelect('wo', 'obj');
        }

        $query = $query->getQuery();
        $this->applyLock($query, $lockMode);

        return $query->getResult();
    }

    /** @return WindowPage<Task> */
    public function findDashboardPage(int $locationId, TaskStatus $status, int $limit): WindowPage
    {
        $query = $this->createQueryBuilder('t')
            ->where('t.location = :locationId')
            ->andWhere('t.status = :status')
            ->setParameter('locationId', $locationId)
            ->setParameter('status', $status);

        $this->orderByLatestTransition($query, $status);

        $query->leftJoin('t.workOrder', 'wo')
            ->leftJoin('wo.workObject', 'obj')
            ->addSelect('wo', 'obj');

        if ($status === TaskStatus::NEW) {
            $query->leftJoin('t.requiredPosition', 'p')->addSelect('p');
        } else {
            $query->innerJoin('t.shift', 's')
                ->innerJoin('s.employee', 'e')
                ->innerJoin('e.user', 'u')
                ->addSelect('s', 'e', 'u');
        }

        return new OffsetPaginator(fetchJoinCollection: false)
            ->paginate($query, Window::fromPageNumberAndSize(1, $limit));
    }

    /**
     * @param list<Shift> $shifts
     * @return array<int, int>
     */
    public function countAcceptedByShifts(array $shifts): array
    {
        if ($shifts === []) {
            return [];
        }

        $counts = $this->createQueryBuilder('t')
            ->select('IDENTITY(t.shift) AS shiftId', 'COUNT(t.id) AS total')
            ->where('t.shift IN (:shifts)')
            ->andWhere('t.status = :status')
            ->setParameter('shifts', $shifts)
            ->setParameter('status', TaskStatus::ACCEPTED)
            ->groupBy('t.shift')
            ->getQuery()
            ->getArrayResult();

        return array_map('intval', array_column($counts, 'total', 'shiftId'));
    }

    /** @return list<Task> */
    public function findUnfinishedByShiftWithChecklist(Shift $shift): array
    {
        $query = $this->createQueryBuilder('t')
            ->leftJoin('t.taskChecklistItems', 'tci')
            ->leftJoin('t.workOrder', 'wo')
            ->leftJoin('wo.workObject', 'obj')
            ->addSelect('tci', 'wo', 'obj')
            ->where('t.shift = :shift')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('shift', $shift)
            ->setParameter('statuses', [
                TaskStatus::ASSIGNED,
                TaskStatus::IN_PROGRESS,
                TaskStatus::SUBMITTED,
            ]);

        $this->orderByLatestTransition($query, TaskStatus::ASSIGNED);

        return $query->addOrderBy('tci.position', 'ASC')
            ->addOrderBy('tci.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findPageByUser(User $user, int $page, TaskFilterDto $filters): WindowPage
    {
        $query = $this->createQueryBuilder('t')
            ->join('t.shift', 's')
            ->join('s.employee', 'e')
            ->leftJoin('t.taskChecklistItems', 'tci')
            ->join('t.location', 'l')
            ->leftJoin('t.workOrder', 'wo')
            ->leftJoin('wo.workObject', 'obj')
            ->addSelect('tci', 'l', 'wo', 'obj')
            ->where('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('t.id', 'DESC');

        $this->applyFilters($query, $filters);

        $query->addOrderBy('tci.position', 'ASC')
            ->addOrderBy('tci.id', 'ASC');

        return $this->paginate($query, $page, fetchJoinCollection: true);
    }

    public function findByIdWithChecklistItems(int $id): ?Task
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.taskChecklistItems', 'tci')
            ->addSelect('tci')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->orderBy('tci.position', 'ASC')
            ->addOrderBy('tci.id', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    public function hasTasksExcludingStatuses(Location|WorkOrder $subject, TaskStatus ...$statuses): bool
    {
        $query = $this->createQueryBuilder('t')
            ->select('t.id')
            ->where($subject instanceof Location ? 't.location = :subject' : 't.workOrder = :subject')
            ->setParameter('subject', $subject)
            ->setMaxResults(1);

        if ($statuses !== []) {
            $query->andWhere('t.status NOT IN (:statuses)')
                ->setParameter('statuses', $statuses);
        }

        return $query->getQuery()->getOneOrNullResult() !== null;
    }

    public function findAcceptedTotalByWorkOrder(WorkOrder $order): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COALESCE(SUM(t.clientPriceSnapshot), 0)')
            ->where('t.workOrder = :order')
            ->andWhere('t.status = :status')
            ->setParameter('order', $order)
            ->setParameter('status', TaskStatus::ACCEPTED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page, TaskFilterDto $filters): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createListQueryBuilder($locationIds)
            ->join('t.location', 'l')
            ->leftJoin('t.shift', 's')
            ->leftJoin('s.employee', 'e')
            ->leftJoin('e.user', 'u')
            ->leftJoin('t.workOrder', 'wo')
            ->leftJoin('wo.workObject', 'obj')
            ->addSelect('l', 's', 'e', 'u', 'wo', 'obj');
        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    /**
     * @param list<WorkOrder> $orders
     * @return list<Task>
     */
    public function findByWorkOrders(array $orders, bool $withEmployee = false): array
    {
        if ($orders === []) {
            return [];
        }

        $query = $this->createQueryBuilder('t')
            ->where('t.workOrder IN (:orders)')
            ->setParameter('orders', $orders)
            ->orderBy('t.id');

        if ($withEmployee) {
            $query->leftJoin('t.shift', 's')
                ->leftJoin('s.employee', 'e')
                ->leftJoin('e.user', 'u')
                ->addSelect('s', 'e', 'u');
        }

        return $query->getQuery()->getResult();
    }

    private function applyFilters(QueryBuilder $query, TaskFilterDto $filters): void
    {
        if ($filters->employeeId !== null) {
            $query->andWhere('s.employee = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        if ($filters->locationId !== null) {
            $query->andWhere('t.location = :locationId')
                ->setParameter('locationId', $filters->locationId);
        }

        if ($filters->taskId !== null) {
            $query->andWhere('t.id = :taskId')
                ->setParameter('taskId', $filters->taskId);
        }

        if ($filters->progress !== null) {
            $query->andWhere('t.status NOT IN (:finished)')
                ->setParameter('finished', self::FINISHED_STATUSES);
            if ($filters->progress === TaskProgress::OVERDUE) {
                $query->andWhere('t.deadlineAt < :now')
                    ->setParameter('now', new \DateTimeImmutable());
            }
        }

        if ($filters->status !== null) {
            $query->andWhere('t.status = :status')
                ->setParameter('status', $filters->status);
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS, searchById: true);
        $this->applySort($query, $filters->sort, TaskFilterDto::SORT_FIELDS);
    }

    /** @param list<int>|null $locationIds */
    private function createListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createQueryBuilder('t')
            ->orderBy('t.name', 'ASC')
            ->addOrderBy('t.id', 'ASC');

        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }

        if ($locationIds !== null) {
            $query->andWhere('t.location IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    /** @return list<array{id: int, name: string}> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, ?array $locationIds): array
    {
        $query = $this->createListQueryBuilder($locationIds);
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS, searchById: true);

        $query->select(...self::AUTOCOMPLETE_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array{id: int, name: string}|null */
    public function findForAutocompleteById(int $id, ?array $locationIds): ?array
    {
        return $this->createListQueryBuilder($locationIds)
            ->select(...self::AUTOCOMPLETE_FIELDS)
            ->andWhere('t.id = :taskId')
            ->setParameter('taskId', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countUnfinishedAtLocation(Location $location): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.location = :location')
            ->andWhere('t.status NOT IN (:finished)')
            ->setParameter('location', $location)
            ->setParameter('finished', self::FINISHED_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<WorkOrder> $orders
     * @return array<int, array{total: int, completed: int, estimated: int, counts: array<string, int>}>
     */
    public function summarizeByWorkOrders(array $orders): array
    {
        if ($orders === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('t')
            ->select('IDENTITY(t.workOrder) AS orderId', 't.status', 'COUNT(t.id) AS total')
            ->addSelect('SUM(t.clientPriceSnapshot) AS estimated')
            ->where('t.workOrder IN (:orders)')
            ->andWhere('t.status <> :cancelled')
            ->setParameter('orders', $orders)
            ->setParameter('cancelled', TaskStatus::CANCELLED)
            ->groupBy('t.workOrder', 't.status')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $id = $row['orderId'];
            $counts[$id] ??= ['total' => 0, 'completed' => 0, 'estimated' => 0, 'counts' => []];
            $counts[$id]['total'] += (int) $row['total'];
            $counts[$id]['estimated'] += (int) $row['estimated'];
            $counts[$id]['counts'][$row['status']->value] = (int) $row['total'];
            if ($row['status'] === TaskStatus::ACCEPTED) {
                $counts[$id]['completed'] = (int) $row['total'];
            }
        }

        return $counts;
    }

    /** @return array<int, array{locationId: int, unfinished: int, unassigned: int, submitted: int, overdue: int}> */
    public function countUnfinishedByLocation(\DateTimeImmutable $now): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('IDENTITY(t.location) AS locationId', 'COUNT(t.id) AS unfinished')
            ->addSelect('SUM(CASE WHEN t.status = :unassigned THEN 1 ELSE 0 END) AS unassigned')
            ->addSelect('SUM(CASE WHEN t.status = :submitted THEN 1 ELSE 0 END) AS submitted')
            ->addSelect('SUM(CASE WHEN t.deadlineAt < :now THEN 1 ELSE 0 END) AS overdue')
            ->where('t.status NOT IN (:finished)')
            ->setParameter('finished', self::FINISHED_STATUSES)
            ->setParameter('unassigned', TaskStatus::NEW)
            ->setParameter('submitted', TaskStatus::SUBMITTED)
            ->setParameter('now', $now)
            ->groupBy('t.location')
            ->addSelect('MAX(CASE WHEN t.status = :unassigned THEN t.id ELSE 0 END) AS HIDDEN newestTask')
            ->orderBy('newestTask', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, null, 'locationId');
    }

    /** @return list<Task> */
    public function findSubmittedForOverview(int $limit): array
    {
        return $this->createOverviewQueryBuilder($limit, TaskStatus::SUBMITTED)
            ->where('t.status = :status')
            ->setParameter('status', TaskStatus::SUBMITTED)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Task> */
    public function findOverdueForOverview(\DateTimeImmutable $now, int $limit): array
    {
        return $this->createOverviewQueryBuilder($limit, TaskStatus::ASSIGNED)
            ->where('t.status NOT IN (:finished)')
            ->andWhere('t.deadlineAt < :now')
            ->setParameter('finished', self::FINISHED_STATUSES)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    private function createOverviewQueryBuilder(int $limit, TaskStatus $transition): QueryBuilder
    {
        $query = $this->createQueryBuilder('t')
            ->innerJoin('t.location', 'l')
            ->leftJoin('t.shift', 's')
            ->leftJoin('s.employee', 'e')
            ->leftJoin('e.user', 'u')
            ->addSelect('l', 's', 'e', 'u')
            ->setMaxResults($limit);

        $this->orderByLatestTransition($query, $transition);

        return $query;
    }

    private function orderByLatestTransition(QueryBuilder $query, TaskStatus $status): void
    {
        $latest = $this->getEntityManager()->createQueryBuilder()
            ->select('MAX(sc.id)')
            ->from(TaskStatusChange::class, 'sc')
            ->where('sc.task = t')
            ->andWhere('sc.toStatus = :transition');

        $query->addSelect('(' . $latest->getDQL() . ') AS HIDDEN latestTransition')
            ->setParameter('transition', $status)
            ->orderBy('latestTransition', 'DESC')
            ->addOrderBy('t.id', 'DESC');
    }
}
