<?php

declare(strict_types=1);

namespace App\Organization\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Organization\Dto\Filter\EmployeeFilterDto;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Payroll\Entity\LedgerEntry;
use App\Shift\Entity\Shift;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Employee>
 */
final class EmployeeRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    private const array SORT_ALIASES = [
        'lastName' => 'u',
        'firstName' => 'u',
    ];
    private const array SEARCH_FIELDS = ['u.lastName', 'u.firstName', 'u.patronymic'];
    private const array AUTOCOMPLETE_FIELDS = ['e.id', 'u.lastName', 'u.firstName', 'u.patronymic'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Employee::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws UniqueConstraintViolationException
     */
    public function save(Employee $employee, bool $flush = true): void
    {
        $this->getEntityManager()->persist($employee);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException При нарушении внешнего ключа
     */
    public function remove(Employee $employee, bool $flush = true): void
    {
        $this->getEntityManager()->remove($employee);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByIdWithUser(int $id, ?LockMode $lockMode = null): ?Employee
    {
        $query = $this->createQueryBuilder('e')
            ->innerJoin('e.user', 'u')
            ->addSelect('u')
            ->where('e.id = :id')
            ->setParameter('id', $id)
            ->getQuery();

        $this->applyLock($query, $lockMode);

        return $query->getOneOrNullResult();
    }

    public function findPage(int $page, EmployeeFilterDto $filters): WindowPage
    {
        $query = $this->createListQueryBuilder();
        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->innerJoin('e.user', 'u')
            ->addSelect('u')
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC')
            ->addOrderBy('e.id', 'ASC');
    }

    public function hasActiveEmployment(User $user): bool
    {
        return $this->count(['user' => $user, 'firedAt' => null]) > 0;
    }

    public function hasRelatedData(Employee $employee): bool
    {
        $entityManager = $this->getEntityManager();
        $assignments = $entityManager->createQueryBuilder()
            ->select('ea.id')
            ->from(EmployeeAssignment::class, 'ea')
            ->where('ea.employee = e');
        $shifts = $entityManager->createQueryBuilder()
            ->select('s.id')
            ->from(Shift::class, 's')
            ->where('s.employee = e');
        $entries = $entityManager->createQueryBuilder()
            ->select('le.id')
            ->from(LedgerEntry::class, 'le')
            ->where('le.employee = e');

        $query = $this->createQueryBuilder('e');
        $expr = $query->expr();

        return $query->select('e.id')
            ->where('e.id = :id')
            ->andWhere($expr->orX(
                $expr->exists($assignments),
                $expr->exists($shifts),
                $expr->exists($entries),
            ))
            ->setParameter('id', $employee->getId())
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    private function applyFilters(QueryBuilder $query, EmployeeFilterDto $filters): void
    {
        if ($filters->employeeId !== null) {
            $query->andWhere('e.id = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        if ($filters->locationId !== null) {
            $assignments = $this->getEntityManager()
                ->createQueryBuilder()
                ->select('ea.id')
                ->from(EmployeeAssignment::class, 'ea')
                ->join('ea.department', 'd')
                ->where('ea.employee = e')
                ->andWhere('ea.endedAt IS NULL')
                ->andWhere('d.location = :locationId');
            $query->andWhere($query->expr()->exists($assignments))
                ->setParameter('locationId', $filters->locationId);
        }

        if ($filters->active !== null) {
            $query->andWhere($filters->active ? 'e.firedAt IS NULL' : 'e.firedAt IS NOT NULL');
        }

        $this->applySearch($query, $filters->search, self::SEARCH_FIELDS);
        $this->applySort(
            $query,
            $filters->sort,
            EmployeeFilterDto::SORT_FIELDS,
            self::SORT_ALIASES,
        );
    }

    private function createAutocompleteQueryBuilder(
        ?array $locationIds,
        EmployeeSearchScope $scope,
        ?User $excludedUser,
    ): QueryBuilder {
        $query = $this->createListQueryBuilder()->select(...self::AUTOCOMPLETE_FIELDS);
        if ($excludedUser !== null) {
            $query->andWhere('e.user <> :excludedUser')
                ->setParameter('excludedUser', $excludedUser);
        }
        if ($scope === EmployeeSearchScope::ALL) {
            return $query;
        }
        if ($scope === EmployeeSearchScope::ACTIVE) {
            if ($excludedUser !== null) {
                $query->andWhere("LOCATE(:admin, CONCAT('', u.roles)) = 0")
                    ->andWhere("LOCATE(:superAdmin, CONCAT('', u.roles)) = 0")
                    ->setParameter('admin', '"' . Role::ADMIN->value . '"')
                    ->setParameter('superAdmin', '"' . Role::SUPER_ADMIN->value . '"');
            }

            return $query->andWhere('e.firedAt IS NULL');
        }

        if ($locationIds === []) {
            return $query->andWhere('1 = 0');
        }

        if ($scope === EmployeeSearchScope::PAYROLL && $locationIds === null) {
            return $query;
        }

        $assignments = $this->getEntityManager()->createQueryBuilder()
            ->select('ea.id')
            ->from(EmployeeAssignment::class, 'ea')
            ->where('ea.employee = e');

        if ($locationIds !== null) {
            $assignments->join('ea.department', 'd')
                ->andWhere('d.location IN (:locationIds)');
            $query->setParameter('locationIds', $locationIds);
        }

        if ($scope === EmployeeSearchScope::PAYROLL) {
            $query->andWhere('e.firedAt IS NULL');
            $assignments->andWhere('ea.endedAt IS NULL');
        } elseif ($scope === EmployeeSearchScope::SHIFTS) {
            $assignments->join(Shift::class, 's', Join::ON, 's.employeeAssignment = ea');
        }

        return $query->andWhere($query->expr()->exists($assignments));
    }

    public function findForAutocompleteById(
        int $id,
        ?array $locationIds,
        EmployeeSearchScope $scope,
        ?User $excludedUser,
    ): ?array {
        return $this->createAutocompleteQueryBuilder($locationIds, $scope, $excludedUser)
            ->andWhere('e.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<array<string, mixed>> */
    public function findForAutocomplete(
        AutocompleteQueryDto $criteria,
        ?array $locationIds,
        EmployeeSearchScope $scope,
        ?User $excludedUser,
    ): array {
        $query = $this->createAutocompleteQueryBuilder($locationIds, $scope, $excludedUser);
        $this->applySearch($query, $criteria->search, self::SEARCH_FIELDS);

        return $this->autocompleteResults($query, $criteria);
    }
}
