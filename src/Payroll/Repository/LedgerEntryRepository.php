<?php

declare(strict_types=1);

namespace App\Payroll\Repository;

use App\Common\Trait\Repository\PaginationTrait;
use App\Common\Trait\Repository\RepositoryQueryTrait;
use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Payroll\Dto\Filter\LedgerEntryFilterDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LedgerEntry>
 */
class LedgerEntryRepository extends ServiceEntityRepository
{
    use PaginationTrait;
    use RepositoryQueryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LedgerEntry::class);
    }

    /**
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     * @throws UniqueConstraintViolationException
     */
    public function save(LedgerEntry $ledgerEntry, bool $flush = true): void
    {
        $this->getEntityManager()->persist($ledgerEntry);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return list<array{employee_id: int, balance: int, journal: int}>
     */
    public function findBalanceDiscrepancies(): array
    {
        $negativeTypes = array_filter(
            LedgerEntryType::cases(),
            static fn (LedgerEntryType $type): bool => $type->sign() < 0,
        );

        $journal = 'COALESCE(SUM(
            CASE WHEN le.type IN (:negativeTypes) THEN -le.amount ELSE le.amount END
        ), 0)';

        $rows = $this->getEntityManager()
            ->createQueryBuilder()
            ->select('e.id AS employee_id', 'e.balance', $journal . ' AS journal')
            ->from(Employee::class, 'e')
            ->leftJoin(LedgerEntry::class, 'le', Join::ON, 'le.employee = e')
            ->groupBy('e.id', 'e.balance')
            ->having('e.balance <> ' . $journal)
            ->setParameter('negativeTypes', $negativeTypes)
            ->orderBy('e.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'employee_id' => (int) $row['employee_id'],
            'balance' => (int) $row['balance'],
            'journal' => (int) $row['journal'],
        ], $rows);
    }

    public function canCorrectAmount(LedgerEntry $originalEntry, int $amount): bool
    {
        $result = $this->createQueryBuilder('le')
            ->select('CASE WHEN COALESCE(SUM(le.amount), 0) <= :available THEN 1 ELSE 0 END')
            ->where('le.correctedEntry = :originalEntry')
            ->setParameter('originalEntry', $originalEntry)
            ->setParameter('available', $originalEntry->getAmount() - $amount)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $result === 1;
    }

    public function findByIdForUser(int $id, User $user): ?LedgerEntry
    {
        return $this->createUserQueryBuilder($user)
            ->andWhere('le.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findPageByUser(User $user, int $page, LedgerEntryFilterDto $filters): WindowPage
    {
        return $this->paginateEntries($this->createUserQueryBuilder($user), $page, $filters);
    }

    public function findPage(int $page, LedgerEntryFilterDto $filters): WindowPage
    {
        $query = $this->createQueryBuilder('le')
            ->addSelect('e', 'u')
            ->innerJoin('le.employee', 'e')
            ->innerJoin('e.user', 'u');

        if ($filters->employeeId !== null) {
            $query->andWhere('e.id = :employeeId')
                ->setParameter('employeeId', $filters->employeeId);
        }

        return $this->paginateEntries($query, $page, $filters);
    }

    private function paginateEntries(QueryBuilder $query, int $page, LedgerEntryFilterDto $filters): WindowPage
    {
        $query->orderBy('le.createdAt', 'DESC')
            ->addOrderBy('le.id', 'DESC');

        $this->applyFilters($query, $filters);

        return $this->paginate($query, $page);
    }

    private function createUserQueryBuilder(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('le')
            ->innerJoin('le.employee', 'e')
            ->where('e.user = :user')
            ->setParameter('user', $user);
    }

    public function findPageByEmployee(
        Employee $employee,
        int $page,
        ?\DateTimeImmutable $day = null,
        ?int $entryId = null,
    ): WindowPage {
        $query = $this->createQueryBuilder('le')
            ->where('le.employee = :employee')
            ->setParameter('employee', $employee)
            ->orderBy('le.createdAt', 'DESC')
            ->addOrderBy('le.id', 'DESC');

        if ($entryId !== null) {
            $query->andWhere('le.id = :entryId')
                ->setParameter('entryId', $entryId);
        } elseif ($day !== null) {
            $start = $day->setTime(0, 0);
            $query->andWhere('le.createdAt >= :start')
                ->andWhere('le.createdAt < :end')
                ->setParameter('start', $start, Types::DATETIMETZ_IMMUTABLE)
                ->setParameter('end', $start->modify('+1 day'), Types::DATETIMETZ_IMMUTABLE);
        }

        return $this->paginate($query, $page);
    }

    private function applyFilters(QueryBuilder $query, LedgerEntryFilterDto $filters): void
    {
        if ($filters->type !== null) {
            $query->andWhere('le.type = :type')
                ->setParameter('type', $filters->type);
        }

        $this->applySearch($query, $filters->search, ['le.comment'], searchById: true);
        $this->applySort($query, $filters->sort, LedgerEntryFilterDto::SORT_FIELDS);
    }
}
