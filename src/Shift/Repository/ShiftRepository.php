<?php

declare(strict_types=1);

namespace App\Shift\Repository;

use App\Common\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Location;
use App\Shift\Dto\ShiftFilterDto;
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
    use RepositoryQueryTrait;

    private const array AUTOCOMPLETE_FIELDS = [
        's.id',
        'u.lastName',
        'u.firstName',
        'u.patronymic',
        'p.name AS positionName'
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

        $query = $this->createListQueryBuilder()
            ->innerJoin('e.user', 'u')
            ->addSelect('e', 'u');

        if ($locationIds !== null) {
            $query->andWhere('l.id IN (:locationIds)')
                ->setParameter('locationIds', $locationIds);
        }

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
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

    public function hasOpenAtLocation(Location $location): bool
    {
        return $this->createQueryBuilder('s')
            ->select('s.id')
            ->join('s.employeeAssignment', 'ea')
            ->join('ea.department', 'd')
            ->where('d.location = :location')
            ->andWhere('s.status = :status')
            ->setParameter('location', $location)
            ->setParameter('status', ShiftStatus::OPEN)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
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
            ->setParameter('statuses', [ShiftStatus::REQUESTED, ShiftStatus::OPEN])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /** @param list<string> $fields */
    private function applyShiftSearch(QueryBuilder $query, ?string $search, array $fields): void
    {
        $search = mb_trim($search ?? '');
        if (ctype_digit($search)) {
            $query->andWhere('s.id = :searchId')
                ->setParameter('searchId', (int) $search);

            return;
        }

        $this->applySearch($query, $search, $fields);
    }

    private function applyFilters(QueryBuilder $query, ShiftFilterDto $filters): void
    {
        if ($filters->employeeId !== null) {
            $query->andWhere('s.employee = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        if ($filters->status !== null) {
            $query->andWhere('s.status = :status')
                ->setParameter('status', $filters->status);
        }

        $this->applyShiftSearch($query, $filters->search, ['l.name', 'd.name', 'p.name']);
        $this->applySort($query, $filters->sort, ShiftFilterDto::SORT_FIELDS);
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(AutocompleteQueryDto $criteria, int $locationId): array
    {
        $query = $this->createAutocompleteQueryBuilder($locationId);
        $this->applyShiftSearch($query, $criteria->search, ['u.lastName', 'u.firstName', 'u.patronymic', 'p.name']);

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
}
