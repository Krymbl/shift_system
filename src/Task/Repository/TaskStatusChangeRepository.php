<?php

declare(strict_types=1);

namespace App\Task\Repository;

use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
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
            ->addSelect('u')
            ->where('tsc.task = :taskId')
            ->setParameter('taskId', $taskId)
            ->orderBy('tsc.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestByTask(Task $task): ?TaskStatusChange
    {
        return $this->findOneBy(['task' => $task], ['id' => 'DESC']);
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

        $changes = $this->createQueryBuilder('tsc')
            ->where('tsc.id IN (' . $latest->getDQL() . ')')
            ->setParameter('tasks', $tasks)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($changes as $change) {
            $result[$change->getTask()->getId()] = $change;
        }

        return $result;
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
