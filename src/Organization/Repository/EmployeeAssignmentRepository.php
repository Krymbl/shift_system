<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Organization\Dto\Filter\EmployeeAssignmentFilterDto;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Location;
use App\Organization\Entity\Position;
use App\Shift\Entity\Shift;
use App\Shift\Enum\ShiftStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EmployeeAssignment>
 */
final class EmployeeAssignmentRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EmployeeAssignment::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(EmployeeAssignment $employeeAssignment, bool $flush = true): void
    {
        $this->getEntityManager()->persist($employeeAssignment);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     */
    public function remove(EmployeeAssignment $employeeAssignment, bool $flush = true): void
    {
        $this->getEntityManager()->remove($employeeAssignment);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByIdWithRelations(int $id): ?EmployeeAssignment
    {
        return $this->createQueryBuilderWithRelations()
            ->where('ea.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(
        ?array $locationIds,
        int $page,
        EmployeeAssignmentFilterDto $filters,
    ): WindowPage {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createQueryBuilderWithRelations()
            ->orderBy('ea.createdAt', 'DESC')
            ->addOrderBy('ea.id', 'DESC');

        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    /** @return list<EmployeeAssignment> */
    public function findActiveByEmployee(Employee $employee, ?LockMode $lockMode = null): array
    {
        $query = $this->createQueryBuilder('ea')
            ->where('ea.employee = :employee')
            ->andWhere('ea.endedAt IS NULL')
            ->setParameter('employee', $employee)
            ->orderBy('ea.id', 'ASC')
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getResult();
    }

    /**
     * @param non-empty-list<Department> $departments
     * @return list<EmployeeAssignment>
     */
    public function findActiveByDepartments(array $departments, ?LockMode $lockMode = null): array
    {
        $query = $this->createQueryBuilder('ea')
            ->innerJoin('ea.employee', 'e')
            ->innerJoin('e.user', 'u')
            ->addSelect('e', 'u')
            ->where('ea.department IN (:departments)')
            ->andWhere('ea.endedAt IS NULL')
            ->setParameter('departments', $departments)
            ->orderBy('ea.id', 'ASC')
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getResult();
    }

    /** @return list<EmployeeAssignment> */
    public function findActiveByUser(User $user): array
    {
        return $this->createActiveAssignmentQueryBuilderForUser($user)
            ->addSelect('d', 'p', 'l')
            ->innerJoin('d.location', 'l')
            ->innerJoin('ea.position', 'p')
            ->andWhere('d.closedAt IS NULL')
            ->andWhere('l.closedAt IS NULL')
            ->andWhere('p.archivedAt IS NULL')
            ->orderBy('ea.createdAt', 'DESC')
            ->addOrderBy('ea.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function hasActiveAssignmentAtLocation(User $user, Location $location): bool
    {
        return $this->createActiveAssignmentQueryBuilderForUser($user)
            ->select('ea.id')
            ->andWhere('d.location = :location')
            ->setParameter('location', $location)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /** @return list<int> */
    public function findActiveLocationIdsByUser(User $user): array
    {
        $ids = $this->createActiveAssignmentQueryBuilderForUser($user)
            ->select('DISTINCT IDENTITY(d.location)')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map('intval', $ids);
    }

    public function sharesActiveLocation(User $actor, Employee $employee): bool
    {
        $query = $this->createActiveAssignmentQueryBuilderForUser($actor);
        $assignments = $this->createQueryBuilder('target')
            ->select('target.id')
            ->join('target.department', 'td')
            ->join('target.employee', 'te')
            ->where('target.employee = :employee')
            ->andWhere('td.location = d.location')
            ->andWhere('te.firedAt IS NULL')
            ->andWhere('target.endedAt IS NULL');

        return $query->select('ea.id')
            ->andWhere($query->expr()->exists($assignments))
            ->setParameter('employee', $employee)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    private function createQueryBuilderWithRelations(): QueryBuilder
    {
        return $this->createQueryBuilder('ea')
            ->innerJoin('ea.employee', 'e')
            ->innerJoin('e.user', 'u')
            ->innerJoin('ea.position', 'p')
            ->innerJoin('ea.department', 'd')
            ->innerJoin('d.location', 'l')
            ->addSelect('e', 'u', 'p', 'd', 'l');
    }

    private function createActiveAssignmentQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('ea')
            ->innerJoin('ea.employee', 'e')
            ->innerJoin('ea.department', 'd')
            ->where('e.firedAt IS NULL')
            ->andWhere('ea.endedAt IS NULL');
    }

    private function createActiveAssignmentQueryBuilderForUser(User $user): QueryBuilder
    {
        return $this->createActiveAssignmentQueryBuilder()
            ->andWhere('e.user = :user')
            ->setParameter('user', $user);
    }

    public function hasActiveForPosition(Position $position): bool
    {
        return $this->createQueryBuilder('ea')
            ->select('ea.id')
            ->where('ea.position = :position')
            ->andWhere('ea.endedAt IS NULL')
            ->setParameter('position', $position)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    private function applyFilters(QueryBuilder $query, EmployeeAssignmentFilterDto $filters): void
    {
        if ($filters->departmentId !== null) {
            $query->andWhere('ea.department = :departmentId')
                ->setParameter('departmentId', $filters->departmentId);
        }

        if ($filters->employeeId !== null) {
            $query->andWhere('ea.employee = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'ea.endedAt IS NULL' : 'ea.endedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, [
            'u.lastName',
            'u.firstName',
            'u.patronymic',
            'd.name',
            'l.name',
            'p.name',
        ]);
        $this->applySort($query, $filters->sort, EmployeeAssignmentFilterDto::SORT_FIELDS);
    }

    public function countEmployeesAtLocation(Location $location): int
    {
        return (int) $this->createActiveAssignmentQueryBuilder()
            ->select('COUNT(DISTINCT e.id)')
            ->andWhere('d.location = :location')
            ->setParameter('location', $location)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<Employee> $employees
     * @param list<int>|null $locationIds
     * @return list<array{employeeId: int, locationName: string, positionName: string, shiftId: ?int}>
     */
    public function findActiveSummaries(array $employees, ?array $locationIds): array
    {
        if ($employees === [] || $locationIds === []) {
            return [];
        }

        $query = $this->createActiveAssignmentQueryBuilder()
            ->select('e.id AS employeeId', 'l.name AS locationName', 'p.name AS positionName', 's.id AS shiftId')
            ->join('d.location', 'l')
            ->join('ea.position', 'p')
            ->leftJoin(Shift::class, 's', Join::ON, 's.employeeAssignment = ea AND s.status = :open')
            ->andWhere('ea.employee IN (:employees)')
            ->setParameter('employees', $employees)
            ->setParameter('open', ShiftStatus::OPEN)
            ->orderBy('l.name')
            ->addOrderBy('p.name')
            ->addOrderBy('ea.id');

        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query->getQuery()
            ->getArrayResult();
    }

    /** @return array<int, int> */
    public function countEmployeesByLocation(): array
    {
        $rows = $this->createActiveAssignmentQueryBuilder()
            ->select('IDENTITY(d.location) AS locationId', 'COUNT(DISTINCT e.id) AS employees')
            ->groupBy('d.location')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'employees', 'locationId');
    }
}
