<?php

declare(strict_types=1);

namespace App\Shift\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Location;
use App\Shift\Dto\Filter\ShiftFilterDto;
use App\Shift\Entity\Shift;
use App\Shift\Enum\ShiftStatus;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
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
    use RepositoryQueryTrait;

    private const array ACTIVE_STATUSES = [ShiftStatus::REQUESTED, ShiftStatus::OPEN];
    private const array AUTOCOMPLETE_FIELDS = [
        's.id',
        'u.lastName',
        'u.firstName',
        'u.patronymic',
        'p.id AS positionId',
        'p.name AS positionName',
    ];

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

    /** @param list<int>|null $locationIds */
    public function findActiveByUser(User $user, ?array $locationIds = null): ?Shift
    {
        return $this->createUserShiftQueryBuilder($user, $locationIds)
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('statuses', self::ACTIVE_STATUSES)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findLatestStatusByUser(User $user): ?ShiftStatus
    {
        $row = $this->createUserShiftQueryBuilder($user, null)
            ->select('s.status')
            ->orderBy('s.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $row['status'] ?? null;
    }

    /** @param list<int>|null $locationIds */
    public function hasHistoryByUser(User $user, ?array $locationIds): bool
    {
        return $this->createUserShiftQueryBuilder($user, $locationIds)
            ->select('s.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /** @param list<int>|null $locationIds */
    private function createUserShiftQueryBuilder(User $user, ?array $locationIds): QueryBuilder
    {
        $query = $this->createListQueryBuilder()
            ->where('e.user = :user')
            ->setParameter('user', $user);

        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }
        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    public function findPageByUser(User $user, int $page, ShiftFilterDto $filters): WindowPage
    {
        $query = $this->createListQueryBuilder()
            ->where('e.user = :user')
            ->setParameter('user', $user);

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    /** @param list<int>|null $locationIds */
    public function findPageByLocationIds(?array $locationIds, int $page, ShiftFilterDto $filters): WindowPage
    {
        if ($locationIds === []) {
            return $this->emptyPage();
        }

        $query = $this->createAdminListQueryBuilder($locationIds);
        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    /** @param list<int>|null $locationIds */
    public function findOpenForAssignment(int $id, ?array $locationIds): ?Shift
    {
        if ($locationIds === []) {
            return null;
        }

        return $this->createAdminListQueryBuilder($locationIds)
            ->andWhere('s.id = :id')
            ->andWhere('s.status = :status')
            ->setParameter('id', $id)
            ->setParameter('status', ShiftStatus::OPEN)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @param list<int>|null $locationIds */
    private function createAdminListQueryBuilder(?array $locationIds): QueryBuilder
    {
        $query = $this->createListQueryBuilder()
            ->innerJoin('e.user', 'u')
            ->addSelect('e', 'u');

        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        return $query;
    }

    private function createShiftQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->innerJoin('s.employeeAssignment', 'ea')
            ->innerJoin('ea.department', 'd')
            ->innerJoin('ea.position', 'p')
            ->innerJoin('s.employee', 'e')
            ->orderBy('s.id', 'DESC');
    }

    private function createListQueryBuilder(): QueryBuilder
    {
        return $this->createShiftQueryBuilder()
            ->innerJoin('d.location', 'l')
            ->addSelect('ea', 'd', 'l', 'p');
    }

    public function countFreeAtLocation(int $locationId): int
    {
        $query = $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->join('s.employeeAssignment', 'ea')
            ->join('ea.department', 'd')
            ->where('d.location = :locationId')
            ->setParameter('locationId', $locationId);
        $this->applyFreeFilter($query);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    private function applyFreeFilter(QueryBuilder $query): void
    {
        $busy = $this->getEntityManager()->createQueryBuilder()
            ->select('t.id')
            ->from(Task::class, 't')
            ->where('t.shift = s')
            ->andWhere('t.status IN (:busyStatuses)');

        $query->andWhere('s.status = :status')
            ->andWhere($query->expr()->not($query->expr()->exists($busy)))
            ->setParameter('status', ShiftStatus::OPEN)
            ->setParameter('busyStatuses', [TaskStatus::ASSIGNED, TaskStatus::IN_PROGRESS]);
    }

    public function hasOpenAtLocation(Location $location): bool
    {
        return $this->createOpenAtLocationQueryBuilder($location)
            ->select('s.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    public function countOpenAtLocation(Location $location): int
    {
        return (int) $this->createOpenAtLocationQueryBuilder($location)
            ->select('COUNT(s.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function createOpenAtLocationQueryBuilder(Location $location): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->join('s.employeeAssignment', 'ea')
            ->join('ea.department', 'd')
            ->where('d.location = :location')
            ->andWhere('s.status = :status')
            ->setParameter('location', $location)
            ->setParameter('status', ShiftStatus::OPEN);
    }

    public function hasActiveForEmployee(Employee $employee): bool
    {
        $query = $this->createQueryBuilder('s')
            ->where('s.employee = :employee')
            ->setParameter('employee', $employee);

        return $this->hasActiveShift($query);
    }

    /** @param non-empty-list<Department> $departments */
    public function hasActiveForDepartments(array $departments): bool
    {
        $query = $this->createQueryBuilder('s')
            ->innerJoin('s.employeeAssignment', 'ea')
            ->where('ea.department IN (:departments)')
            ->setParameter('departments', $departments);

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
            ->setParameter('statuses', self::ACTIVE_STATUSES)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    private function applyFilters(QueryBuilder $query, ShiftFilterDto $filters): void
    {
        if ($filters->locationId !== null) {
            $query->andWhere('d.location = :locationId')
                ->setParameter('locationId', $filters->locationId);
        }

        if ($filters->employeeId !== null) {
            $query->andWhere('s.employee = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        if ($filters->free) {
            $this->applyFreeFilter($query);
        } elseif ($filters->status !== null) {
            $query->andWhere('s.status = :status')
                ->setParameter('status', $filters->status);
        }

        $this->applySearch($query, $filters->search, ['l.name', 'd.name', 'p.name'], searchById: true);
        $this->applySort($query, $filters->sort, ShiftFilterDto::SORT_FIELDS);
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, int $locationId): array
    {
        $query = $this->createAutocompleteQueryBuilder($locationId);
        $this->applySearch(
            $query,
            $criteria->search,
            ['u.lastName', 'u.firstName', 'u.patronymic', 'p.name'],
            searchById: true,
        );

        return $this->autocompleteResults($query, $criteria);
    }

    /** @return array<string, mixed>|null */
    public function findForAutocompleteById(int $id, int $locationId): ?array
    {
        return $this->createAutocompleteQueryBuilder($locationId)
            ->andWhere('s.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createAutocompleteQueryBuilder(int $locationId): QueryBuilder
    {
        return $this->createShiftQueryBuilder()
            ->innerJoin('e.user', 'u')
            ->select(...self::AUTOCOMPLETE_FIELDS)
            ->andWhere('d.location = :locationId')
            ->andWhere('s.status = :status')
            ->setParameter('locationId', $locationId)
            ->setParameter('status', ShiftStatus::OPEN);
    }

    /** @return array<int, array{locationId: int, opened: int, requested: int}> */
    public function countActiveByLocation(): array
    {
        $rows = $this->createQueryBuilder('s')
            ->select('IDENTITY(d.location) AS locationId')
            ->addSelect('SUM(CASE WHEN s.status = :opened THEN 1 ELSE 0 END) AS opened')
            ->addSelect('SUM(CASE WHEN s.status = :requested THEN 1 ELSE 0 END) AS requested')
            ->join('s.employeeAssignment', 'ea')
            ->join('ea.department', 'd')
            ->where('s.status IN (:opened, :requested)')
            ->setParameter('opened', ShiftStatus::OPEN)
            ->setParameter('requested', ShiftStatus::REQUESTED)
            ->groupBy('d.location')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, null, 'locationId');
    }

    /** @return list<Shift> */
    public function findLatestRequests(int $limit): array
    {
        return $this->createListQueryBuilder()
            ->innerJoin('e.user', 'u')
            ->addSelect('e', 'u')
            ->where('s.status = :status')
            ->setParameter('status', ShiftStatus::REQUESTED)
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
