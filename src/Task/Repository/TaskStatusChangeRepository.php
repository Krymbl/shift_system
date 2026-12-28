<?php

declare(strict_types=1);

namespace App\Task\Repository;

use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use App\Task\Enum\TaskStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TaskStatusChange>
 */
final class TaskStatusChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TaskStatusChange::class);
    }

    public function save(TaskStatusChange $taskStatusChange, bool $flush = true): void
    {
        $this->getEntityManager()->persist($taskStatusChange);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /** @return list<TaskStatusChange> */
    public function findAllByTaskId(int $taskId): array
    {
        return $this->createQueryBuilder('tsc')
            ->leftJoin('tsc.changedBy', 'u')
            ->leftJoin('tsc.shift', 's')
            ->leftJoin('s.employee', 'e')
            ->leftJoin('e.user', 'performer')
            ->addSelect('u', 's', 'e', 'performer')
            ->where('tsc.task = :taskId')
            ->setParameter('taskId', $taskId)
            ->orderBy('tsc.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestIdByTask(Task $task): ?int
    {
        $id = $this->createQueryBuilder('tsc')
            ->select('MAX(tsc.id)')
            ->where('tsc.task = :task')
            ->setParameter('task', $task)
            ->getQuery()
            ->getSingleScalarResult();

        return $id === null ? null : (int) $id;
    }

    /**
     * @param list<Task> $tasks
     * @return array<int, int>
     */
    public function findLatestIdsByTasks(array $tasks): array
    {
        if ($tasks === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('tsc')
            ->select('IDENTITY(tsc.task) AS taskId', 'MAX(tsc.id) AS changeId')
            ->where('tsc.task IN (:tasks)')
            ->setParameter('tasks', $tasks)
            ->groupBy('tsc.task')
            ->getQuery()
            ->getArrayResult();

        return array_map('intval', array_column($rows, 'changeId', 'taskId'));
    }

    /** @return array<int, TaskStatusChange> */
    public function findLatestByTasks(array $tasks): array
    {
        if ($tasks === []) {
            return [];
        }

        $latest = $this->createQueryBuilder('latestTsc')
            ->select('MAX(latestTsc.id)')
            ->where('latestTsc.task IN (:tasks)')
            ->groupBy('latestTsc.task');

        $query = $this->createQueryBuilder('tsc');
        $changes = $query->where($query->expr()->in('tsc.id', $latest->getDQL()))
            ->setParameter('tasks', $tasks)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($changes as $change) {
            $result[$change->getTask()->getId()] = $change;
        }

        return $result;
    }

    //todo зачем этот метод а
    /** @param list<Task> $tasks */
    public function findRemovalStates(array $tasks): array
    {
        if (!$tasks) {
            return [];
        }

        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.task) AS taskId', 'MAX(c.id) AS lastChangeId')
            ->addSelect('MAX(CASE WHEN c.toStatus = :assigned THEN 1 ELSE 0 END) AS assigned')
            ->where('c.task IN (:tasks)')
            ->setParameter('tasks', $tasks)
            ->setParameter('assigned', TaskStatus::ASSIGNED)
            ->groupBy('c.task')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, null, 'taskId');
    }

    public function wasAssigned(Task $task): bool
    {
        return $this->createQueryBuilder('tsc')
            ->select('tsc.id')
            ->where('tsc.task = :task')
            ->andWhere('tsc.toStatus = :status')
            ->setParameter('status', TaskStatus::ASSIGNED)
            ->setParameter('task', $task)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }
}
