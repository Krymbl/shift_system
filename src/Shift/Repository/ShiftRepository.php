<?php

declare(strict_types=1);

namespace App\Shift\Repository;

use App\Identity\Entity\User;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Location;
use App\Shift\Entity\Shift;
use App\Shift\Enum\ShiftStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Shift>
 */
final class ShiftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Shift::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Shift $shift, bool $flush = true): void
    {
        $this->getEntityManager()->persist($shift);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function remove(Shift $shift, bool $flush = true): void
    {
        $this->getEntityManager()->remove($shift);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     * @throws UniqueConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    /** @return list<Shift> */
    public function findAllByUser(User $user): array
    {
        return $this->createListQueryBuilder()
            ->where('e.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int>|null $locationIds null — все точки, [] — ни одной
     * @return list<Shift>
     */
    public function findAllByLocationIds(?array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        $query = $this->createListQueryBuilder();
        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query->getQuery()
            ->getResult();
    }

    private function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->addSelect('ea', 'd', 'l', 'p', 'e', 'u')
            ->innerJoin('s.employeeAssignment', 'ea')
            ->innerJoin('ea.department', 'd')
            ->innerJoin('d.location', 'l')
            ->innerJoin('ea.position', 'p')
            ->innerJoin('s.employee', 'e')
            ->innerJoin('e.user', 'u')
            ->orderBy('s.id', 'DESC');
    }

    /** @return list<Shift> */
    public function findOpenByLocation(Location $location): array
    {
        return $this->createQueryBuilder('s')
            ->addSelect('ea', 'p', 'e', 'u')
            ->join('s.employeeAssignment', 'ea')
            ->join('ea.department', 'd')
            ->join('ea.position', 'p')
            ->join('s.employee', 'e')
            ->join('e.user', 'u')
            ->where('d.location = :location')
            ->andWhere('s.status = :status')
            ->setParameter('location', $location)
            ->setParameter('status', ShiftStatus::OPEN)
            ->orderBy('u.lastName')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult();
    }

    public function hasOpenForEmployee(Employee $employee): bool
    {
        return $this->count(['employee' => $employee, 'status' => ShiftStatus::OPEN]) > 0;
    }

    public function hasOpenForDepartment(Department $department): bool
    {
        return (bool) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->join('s.employeeAssignment', 'ea')
            ->where('ea.department = :department')
            ->andWhere('s.status = :status')
            ->setParameter('department', $department)
            ->setParameter('status', ShiftStatus::OPEN)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasOpenForAssignment(EmployeeAssignment $assignment): bool
    {
        return $this->count(['employeeAssignment' => $assignment, 'status' => ShiftStatus::OPEN]) > 0;
    }
}
