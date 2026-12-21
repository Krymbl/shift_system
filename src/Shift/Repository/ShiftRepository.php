<?php

declare(strict_types=1);

namespace App\Shift\Repository;

use App\Common\Trait\Repository\PaginationTrait;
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
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Shift>
 */
final class ShiftRepository extends ServiceEntityRepository
{
    use PaginationTrait;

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

    public function findPageByUser(User $user, int $page): WindowPage
    {
        $query = $this->createListQueryBuilder()
            ->where('e.user = :user')
            ->setParameter('user', $user);

        return $this->paginate($query, $page);
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createListQueryBuilder();
        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $this->paginate($query, $page);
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

    public function hasActiveForEmployee(Employee $employee): bool
    {
        $query = $this->createQueryBuilder('s')
            ->where('s.employee = :employee')
            ->setParameter('employee', $employee);

        return $this->hasActiveShift($query);
    }

    public function hasActiveForDepartment(Department $department): bool
    {
        $query = $this->createQueryBuilder('s')
            ->innerJoin('s.employeeAssignment', 'ea')
            ->where('ea.department = :department')
            ->setParameter('department', $department);

        return $this->hasActiveShift($query);
    }

    public function hasActiveForAssignment(EmployeeAssignment $assignment): bool
    {
        $query = $this->createQueryBuilder('s')
            ->where('s.employeeAssignment = :assignment')
            ->setParameter('assignment', $assignment);

        return $this->hasActiveShift($query);
    }

    public function hasActiveForUser(User $user): bool
    {
        $query = $this->createQueryBuilder('s')
            ->innerJoin('s.employee', 'e')
            ->where('e.user = :user')
            ->setParameter('user', $user);

        return $this->hasActiveShift($query);
    }

    private function hasActiveShift(QueryBuilder $query): bool
    {
        return $query->select('s.id')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('statuses', [ShiftStatus::REQUESTED, ShiftStatus::OPEN])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }
}
