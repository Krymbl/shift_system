<?php

declare(strict_types=1);

namespace App\Payroll\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\Filter\LedgerEntryFilterDto;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryNotFoundException;
use App\Payroll\Exception\LedgerEntryOperationAlreadyRecordedException as OperationAlreadyRecordedException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException as ShiftAlreadyRecordedException;
use App\Payroll\Exception\LedgerEntryTaskAlreadyRecordedException as TaskAlreadyRecordedException;
use App\Payroll\Repository\LedgerEntryRepository;
use App\Payroll\Security\LedgerEntryPolicy;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;

final readonly class LedgerEntryService
{
    private const array UNIQUE_EXCEPTIONS = [
        'ledger_entry_operation_uniq' => OperationAlreadyRecordedException::class,
        'ledger_entry_shift_uniq' => ShiftAlreadyRecordedException::class,
        'ledger_entry_task_uniq' => TaskAlreadyRecordedException::class,
    ];

    public function __construct(
        private LedgerEntryRepository $repository,
        private LedgerEntryPolicy $policy,
        private EmployeeService $employeeService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryInvalidException
     * @throws OperationAlreadyRecordedException
     */
    public function createManual(LedgerEntrySaveDto $dto, User $actor): LedgerEntry
    {
        $employee = $this->employeeService->getById($dto->employeeId);
        $entry = LedgerEntry::manual(
            type: $dto->type,
            employee: $employee,
            amount: $dto->amount,
            comment: $dto->comment,
            operationId: $dto->operationId,
            createdBy: $actor,
            correctedEntry: $dto->correctedEntry,
        );

        /** @noinspection PhpUnhandledExceptionInspection */
        $this->record($entry);

        return $entry;
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryInvalidException
     * @throws TaskAlreadyRecordedException
     */
    public function accrueForTask(Task $task): void
    {
        if ($task->getStatus() !== TaskStatus::ACCEPTED) {
            throw new LedgerEntryInvalidException('Начислить оплату можно только за принятую задачу');
        }

        $amount = $task->getEmployeePaySnapshot();
        if ($amount === 0) {
            return;
        }

        $shift = $task->getShift()
            ?? throw new LedgerEntryInvalidException('У задачи отсутствует смена');

        /** @noinspection PhpUnhandledExceptionInspection */
        $this->record(LedgerEntry::byTask($task, $amount, $shift->getEmployee()));
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryInvalidException
     * @throws ShiftAlreadyRecordedException
     */
    public function accrueForShift(Shift $shift): void
    {
        if (!$shift->isClosed()) {
            throw new LedgerEntryInvalidException('Начислить оплату можно только за закрытую смену');
        }

        $amount = $this->calculateShiftAmount($shift);
        if ($amount === 0) {
            return;
        }

        /** @noinspection PhpUnhandledExceptionInspection */
        $this->record(LedgerEntry::byShift($shift, $amount));
    }

    /**
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryInvalidException
     * @throws OperationAlreadyRecordedException
     */
    private function ensureCanRecord(LedgerEntry $entry): void
    {
        $actor = $entry->getCreatedBy();
        if ($actor === null) {
            return;
        }

        $employee = $entry->getEmployee();
        $type = $entry->getType();
        if (!$this->policy->canCreate($actor, $type, $employee)) {
            throw new LedgerEntryCreationNotAllowedException();
        }

        if ($this->repository->count(['operationId' => $entry->getOperationId()]) > 0) {
            throw new OperationAlreadyRecordedException();
        }

        if ($type === LedgerEntryType::PAYOUT && $entry->getAmount() > $employee->getBalance()) {
            throw new LedgerEntryInvalidException('Сумма выплаты превышает баланс сотрудника');
        }

        $originalEntry = $entry->getCorrectedEntry();
        if ($originalEntry === null) {
            return;
        }

        if ($originalEntry->getEmployee()->getId() !== $employee->getId()) {
            throw new LedgerEntryInvalidException('Исходная запись принадлежит другому сотруднику');
        }
        if ($type->sign() === $originalEntry->getType()->sign()) {
            throw new LedgerEntryInvalidException('Привязанная корректировка должна уменьшать эффект исходной записи');
        }
        if (!$this->repository->canCorrectAmount($originalEntry, $entry->getAmount())) {
            throw new LedgerEntryInvalidException('Суммарная корректировка превышает сумму исходной записи');
        }
    }

    /** @throws LedgerEntryInvalidException */
    private function calculateShiftAmount(Shift $shift): int
    {
        $openedAt = $shift->getOpenedAt();
        $closedAt = $shift->getClosedAt();
        $rate = $shift->getHourlyRate();
        if ($openedAt === null || $closedAt === null || $closedAt < $openedAt || $rate === null || $rate < 0) {
            throw new LedgerEntryInvalidException('Проверьте время и ставку смены');
        }

        $minutes = intdiv($closedAt->getTimestamp() - $openedAt->getTimestamp(), 60);
        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        $partial = (int) round($rate * $remaining / 60);

        return $hours * $rate + $partial;
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryInvalidException
     * @throws OperationAlreadyRecordedException
     * @throws ShiftAlreadyRecordedException
     * @throws TaskAlreadyRecordedException
     */
    private function record(LedgerEntry $entry): void
    {
        try {
            $this->entityManager->wrapInTransaction(function () use ($entry): void {
                $employee = $this->employeeService->getById(
                    $entry->getEmployee()->getId(),
                    LockMode::PESSIMISTIC_WRITE,
                );

                $this->ensureCanRecord($entry);

                $change = $entry->getType()->sign() * $entry->getAmount();
                $balance = $employee->getBalance();

                if (
                    ($change > 0 && $balance > PHP_INT_MAX - $change)
                    || ($change < 0 && $balance < PHP_INT_MIN - $change)
                ) {
                    throw new LedgerEntryInvalidException('Итоговый баланс выходит за допустимый диапазон');
                }

                $employee->applyLedgerAmount($change);
                $this->repository->save($entry, false);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /**
     * @throws LedgerEntryNotFoundException
     */
    public function getByIdForUser(int $id, User $user): LedgerEntry
    {
        return $this->repository->findByIdForUser($id, $user) ?? throw new LedgerEntryNotFoundException();
    }

    /** @throws LedgerEntryNotFoundException */
    public function getByIdForEmployee(int $id, Employee $employee): LedgerEntry
    {
        return $this->repository->findOneBy(['id' => $id, 'employee' => $employee])
            ?? throw new LedgerEntryNotFoundException();
    }

    public function getPageByEmployee(
        Employee $employee,
        int $page,
        ?\DateTimeImmutable $day,
        ?int $entryId = null,
    ): WindowPage {
        return $this->repository->findPageByEmployee($employee, $page, $day, $entryId);
    }

    /** @throws LedgerEntryNotFoundException */
    public function getById(int $id): LedgerEntry
    {
        return $this->repository->find($id) ?? throw new LedgerEntryNotFoundException();
    }

    public function getPage(int $page, LedgerEntryFilterDto $filters): WindowPage
    {
        return $this->repository->findPage($page, $filters);
    }

    public function getPageByUser(User $user, int $page, LedgerEntryFilterDto $filters): WindowPage
    {
        return $this->repository->findPageByUser($user, $page, $filters);
    }

    /** @return list<array{employee_id: int, balance: int, journal: int}> */
    public function getBalanceDiscrepancies(): array
    {
        return $this->repository->findBalanceDiscrepancies();
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): OperationAlreadyRecordedException|ShiftAlreadyRecordedException|TaskAlreadyRecordedException {
        /** @var OperationAlreadyRecordedException|ShiftAlreadyRecordedException|TaskAlreadyRecordedException */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
