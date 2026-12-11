<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Organization\Entity\EmployeeAssignment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EmployeeAssignment>
 */
final class EmployeeAssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EmployeeAssignment::class);
    }

    public function save(EmployeeAssignment $employeeAssignment, bool $flush = true): void
    {
        $this->getEntityManager()->persist($employeeAssignment);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(EmployeeAssignment $employeeAssignment, bool $flush = true): void
    {
        $this->getEntityManager()->remove($employeeAssignment);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @param array<string> $relations
     * список, возможные значения - [employee, position, department]
     */
    public function findByIdWithRelations(int $id, array $relations, ?LockMode $lockMode): ?EmployeeAssignment
    {
        $query = $this->createQueryBuilder('ea');

        if (in_array('employee', $relations, true)) {
            $query->innerJoin('ea.employee', 'e')
            ->addSelect('e');
        }

        if (in_array('position', $relations, true)) {
            $query->innerJoin('ea.position', 'p')
                ->addSelect('p');
        }

        if (in_array('department', $relations, true)) {
            $query->innerJoin('ea.department', 'd')
                ->addSelect('d');
        }

        $query = $query->where('ea.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true); //обновить поля объектов значениями из результата запроса
        }

        return $query->getOneOrNullResult();
    }

    public function findAllWithRelations(array $relations): array
    {
        $query = $this->createQueryBuilder('ea')->addOrderBy('ea.createdAt', 'DESC');

        if (in_array('employee', $relations, true)) {
            $query->innerJoin('ea.employee', 'e')
                ->addSelect('e');
        }

        if (in_array('position', $relations, true)) {
            $query->innerJoin('ea.position', 'p')
                ->addSelect('p');
        }

        if (in_array('department', $relations, true)) {
            $query->innerJoin('ea.department', 'd')
                ->addSelect('d');
        }

        return $query->getQuery()->getResult();
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
