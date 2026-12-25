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
use App\Task\Enum\TaskStatus;
use App\WorkOrder\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
final class TaskRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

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
     * @return list<Task>
     */
    public function findUnfinishedByShifts(array $shifts, ?LockMode $lockMode = null): array
    {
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
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getResult();
    }

    public function findPageByUser(User $user, int $page, TaskFilterDto $filters): WindowPage
    {
        $query = $this->createQueryBuilder('t')
            ->join('t.shift', 's')
            ->join('s.employee', 'e')
            ->leftJoin('t.taskChecklistItems', 'tci')
            ->addSelect('tci')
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

    public function findAcceptedTotalByWorkOrder(WorkOrder $order): string
    {
        return (string) $this->createQueryBuilder('t')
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

        $query = $this->createListQueryBuilder($locationIds);
        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    /** @return list<Task> */
    public function findAllByWorkOrder(WorkOrder $order): array
    {
        return $this->findBy(['workOrder' => $order], ['id' => 'ASC']);
    }

    private function applyTaskSearch(QueryBuilder $query, ?string $search): void
    {
        if ($search !== null && ctype_digit($search)) {
            $query->andWhere('t.id = :searchId')
                ->setParameter('searchId', (int) $search);

            return;
        }

        $this->applySearch($query, $search, self::SEARCH_FIELDS);
    }

    private function applyFilters(QueryBuilder $query, TaskFilterDto $filters): void
    {
        if ($filters->taskId !== null) {
            $query->andWhere('t.id = :taskId')
                ->setParameter('taskId', $filters->taskId);
        }

        if ($filters->status !== null) {
            $query->andWhere('t.status = :status')
                ->setParameter('status', $filters->status);
        }

        $this->applyTaskSearch($query, $filters->search);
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
        $this->applyTaskSearch($query, $criteria->search);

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
}
