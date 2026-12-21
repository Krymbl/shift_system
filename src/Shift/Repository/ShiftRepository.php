<?php

declare(strict_types=1);

namespace App\Shift\Repository;

use App\Common\Trait\PaginationTrait;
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
        return $this->count(['employee' => $employee, 'status' => [ShiftStatus::REQUESTED, ShiftStatus::OPEN]]) > 0;
    }

    public function hasActiveForDepartment(Department $department): bool
    {
        return $this->createQueryBuilder('s')
            ->select('s.id')
            ->join('s.employeeAssignment', 'ea')
            ->where('ea.department = :department')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('department', $department)
            ->setParameter('statuses', [ShiftStatus::REQUESTED, ShiftStatus::OPEN])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    public function hasActiveForAssignment(EmployeeAssignment $assignment): bool
    {
        return $this->count(['employeeAssignment' => $assignment, 'status' => [ShiftStatus::REQUESTED, ShiftStatus::OPEN]]) > 0;
    }

    public function hasActiveForUser(User $user): bool
    {
        return $this->createQueryBuilder('s')
            ->select('s.id')
            ->innerJoin('s.employee', 'e')
            ->where('e.user = :user')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', [ShiftStatus::REQUESTED, ShiftStatus::OPEN])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }
}
