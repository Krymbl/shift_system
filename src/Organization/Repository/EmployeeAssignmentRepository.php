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
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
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
        return $this->createQueryBuilder('ea')
            ->innerJoin('ea.employee', 'e')
            ->addSelect('e')
            ->innerJoin('e.user', 'u')
            ->addSelect('u')
            ->innerJoin('ea.position', 'p')
            ->addSelect('p')
            ->innerJoin('ea.department', 'd')
            ->addSelect('d')
            ->innerJoin('d.location', 'l')
            ->addSelect('l')
            ->where('ea.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page, EmployeeAssignmentFilterDto $filters): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createQueryBuilder('ea')
            ->innerJoin('ea.employee', 'e')
            ->innerJoin('e.user', 'u')
            ->innerJoin('ea.position', 'p')
            ->innerJoin('ea.department', 'd')
            ->innerJoin('d.location', 'l')
            ->addSelect('e', 'u', 'p', 'd', 'l')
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
        return $this->createActiveAssignmentQueryBuilder($user)
            ->addSelect('d', 'p', 'l')
            ->innerJoin('d.location', 'l')
            ->innerJoin('ea.position', 'p')
            ->andWhere('d.closedAt IS NULL')
            ->andWhere('l.closedAt IS NULL')
            ->andWhere('p.archivedAt IS NULL')
            ->orderBy('l.name', 'ASC')
            ->addOrderBy('d.name', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function hasActiveAssignmentAtLocation(User $user, Location $location): bool
    {
        return $this->createActiveAssignmentQueryBuilder($user)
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
        $ids = $this->createActiveAssignmentQueryBuilder($user)
            ->select('DISTINCT IDENTITY(d.location)')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map('intval', $ids);
    }

    public function sharesActiveLocation(User $actor, Employee $employee): bool
    {
        $query = $this->createActiveAssignmentQueryBuilder($actor);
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

    private function createActiveAssignmentQueryBuilder(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('ea')
            ->innerJoin('ea.employee', 'e')
            ->innerJoin('ea.department', 'd')
            ->where('e.firedAt IS NULL')
            ->andWhere('ea.endedAt IS NULL')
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
        if ($filters->employeeId !== null) {
            $query->andWhere('ea.employee = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'ea.endedAt IS NULL' : 'ea.endedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, ['u.lastName', 'u.firstName', 'u.patronymic', 'd.name', 'l.name', 'p.name']);
        $this->applySort($query, $filters->sort, EmployeeAssignmentFilterDto::SORT_FIELDS);
    }
}
