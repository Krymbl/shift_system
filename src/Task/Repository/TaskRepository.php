<?php

declare(strict_types=1);

namespace App\Task\Repository;

use App\Identity\Entity\User;
use App\Organization\Entity\Location;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use App\WorkOrder\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
final class TaskRepository extends ServiceEntityRepository
{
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
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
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

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getResult();
    }

    /** @return list<Task> */
    public function findAllByUser(User $user): array
    {
        return $this->createQueryBuilder('t')
            ->join('t.shift', 's')
            ->join('s.employee', 'e')
            ->leftJoin('t.taskChecklistItems', 'tci')
            ->addSelect('tci')
            ->where('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('t.id', 'DESC')
            ->addOrderBy('tci.position', 'ASC')
            ->addOrderBy('tci.id', 'ASC')
            ->getQuery()
            ->getResult();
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

    /**
     * @param list<int>|null $locationIds null — все точки, [] — ни одной
     * @return list<Task>
     */
    public function findAllByLocationIds(?array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        $criteria = $locationIds === null ? [] : ['location' => $locationIds];

        return $this->findBy($criteria, ['name' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Task> */
    public function findAllByWorkOrder(WorkOrder $order): array
    {
        return $this->findBy(['workOrder' => $order], ['id' => 'ASC']);
    }
}
