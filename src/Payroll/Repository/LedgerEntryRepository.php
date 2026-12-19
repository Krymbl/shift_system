<?php

declare(strict_types=1);

namespace App\Payroll\Repository;

use App\Organization\Entity\Employee;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LedgerEntry>
 */
final class LedgerEntryRepository extends ServiceEntityRepository
{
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

    /** @return list<LedgerEntry> */
    public function findAll(): array
    {
        return $this->findBy([], [
            'createdAt' => 'DESC',
            'id' => 'DESC',
        ]);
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
            ->setParameter('negativeTypes', array_column($negativeTypes, 'value'))
            ->orderBy('e.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'employee_id' => (int) $row['employee_id'],
            'balance' => (string) $row['balance'],
            'journal' => (string) $row['journal'],
        ], $rows);
    }

    public function canCorrectAmount(LedgerEntry $original, int $amount): bool
    {
        $result = $this->createQueryBuilder('le')
            ->select('CASE WHEN COALESCE(SUM(le.amount), 0) <= :available THEN 1 ELSE 0 END')
            ->where('le.correctedEntry = :original')
            ->setParameter('original', $original)
            ->setParameter('available', $original->getAmount() - $amount)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $result === 1;
    }

    public function createListByEmployeeQueryBuilder(Employee $employee): QueryBuilder
    {
        return $this->createQueryBuilder('le')
            ->where('le.employee = :employee')
            ->setParameter('employee', $employee)
            ->orderBy('le.createdAt', 'DESC')
            ->addOrderBy('le.id', 'DESC');
    }

    /** @return list<LedgerEntry> */
    public function findAllByEmployee(Employee $employee): array
    {
        return $this->createListByEmployeeQueryBuilder($employee)
            ->getQuery()
            ->getResult();
    }
}
