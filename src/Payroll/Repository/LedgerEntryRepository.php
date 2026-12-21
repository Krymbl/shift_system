<?php

declare(strict_types=1);

namespace App\Payroll\Repository;

use App\Common\Trait\PaginationTrait;
use App\Organization\Entity\Employee;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LedgerEntry>
 */
final class LedgerEntryRepository extends ServiceEntityRepository
{
    use PaginationTrait;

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
     * @noinspection PhpDocRedundantThrowsInspection
     * @throws ForeignKeyConstraintViolationException
     * @throws UniqueConstraintViolationException
     */
    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    /**
     * @return list<array{employee_id: int, balance: string, journal: string}>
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
            'balance' => (string) $row['balance'],
            'journal' => (string) $row['journal'],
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

    /** вписать для filter params ['DateTimeImmutable $start, DateTimeImmutable $end, $entryId' */
    public function findPageByEmployeeAndFilters(Employee $employee, array $filters): WindowPage
    {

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
}
