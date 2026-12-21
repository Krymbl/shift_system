<?php

declare(strict_types=1);

namespace App\Payroll\Service;

use App\Common\Util\UniqueViolationMapper;
use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryNotFoundException;
use App\Payroll\Exception\LedgerEntryOperationAlreadyRecordedException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException;
use App\Payroll\Exception\LedgerEntryTaskAlreadyRecordedException;
use App\Payroll\Repository\LedgerEntryRepository;
use App\Payroll\Security\LedgerEntryPolicy;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class LedgerEntryService
{
    private const array UNIQUE_EXCEPTIONS = [
        'ledger_entry_operation_uniq' => LedgerEntryOperationAlreadyRecordedException::class,
        'ledger_entry_shift_uniq' => LedgerEntryShiftAlreadyRecordedException::class,
        'ledger_entry_task_uniq' => LedgerEntryTaskAlreadyRecordedException::class,
    ];

    public function __construct(
        private LedgerEntryRepository $repository,
        private LedgerEntryPolicy $policy,
        private EmployeeService $employeeService,
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryNotFoundException
     * @throws LedgerEntryOperationAlreadyRecordedException
     * @throws LedgerEntryShiftAlreadyRecordedException
     * @throws LedgerEntryTaskAlreadyRecordedException
     */
    public function create(LedgerEntrySaveDto $dto, ?User $createdBy = null): ?LedgerEntry
    {
        if ($dto->type === LedgerEntryType::SHIFT && $dto->shift !== null && $createdBy === null) {
            $dto->amount = $this->calculateShiftAmount($dto->shift);
            if ($dto->amount === 0) {
                return null;
            }
        }

        $this->validateDto($dto);
        $type = $dto->type;
        if (!$this->policy->canCreate($createdBy, $type)) {
            throw new LedgerEntryCreationNotAllowedException('Недостаточно прав для создания этого типа записи');
        }

        return $this->entityManager->wrapInTransaction(function () use ($dto, $createdBy, $type): LedgerEntry {
            $employee = $this->employeeService->getById(
                $dto->employee->getId(),
                withUser: false,
                lockMode: LockMode::PESSIMISTIC_WRITE
            );

            if (
                $createdBy !== null
                && $type !== LedgerEntryType::PAYOUT
                && !$this->policy->canCreateForEmployee($createdBy, $employee)
            ) {
                throw new LedgerEntryCreationNotAllowedException();
            }

            if ($this->repository->findOneBy(['operationId' => $dto->operationId]) !== null) {
                throw new LedgerEntryOperationAlreadyRecordedException();
            }

            $entry = match ($type) {
                LedgerEntryType::SHIFT => $this->createByShift($dto, $employee),
                LedgerEntryType::TASK => $this->createByTask($dto, $employee),
                LedgerEntryType::BONUS, LedgerEntryType::PENALTY =>
                    LedgerEntry::manual($type, $employee, $dto->amount, $dto->comment, $dto->operationId, $createdBy),
                LedgerEntryType::PAYOUT => $this->createPayout($dto, $employee, $createdBy),
                LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS =>
                    $this->createCorrection($dto, $employee, $createdBy, $type),
            };

            $this->record($entry);

            return $entry;
        });
    }

    /**
     * @throws LedgerEntryInvalidException
     */
    private function createByTask(LedgerEntrySaveDto $dto, Employee $employee): LedgerEntry
    {
        $task = $dto->task;
        $shift = $task->getShift() ?? throw new LedgerEntryInvalidException('У задачи отсутствует смена');
        if ($task->getStatus() !== TaskStatus::ACCEPTED) {
            throw new LedgerEntryInvalidException('Начислить оплату можно только за принятую задачу');
        }
        if ($shift->getEmployee()->getId() !== $employee->getId()) {
            throw new LedgerEntryInvalidException('Сотрудник не совпадает с исполнителем задачи');
        }
        if ($dto->amount !== $task->getEmployeePaySnapshot()) {
            throw new LedgerEntryInvalidException('Сумма начисления должна совпадать с оплатой задачи');
        }

        return LedgerEntry::byTask($task, $dto->amount, $employee, $dto->operationId);
    }

    /**
     * @throws LedgerEntryInvalidException
     */
    private function createByShift(LedgerEntrySaveDto $dto, Employee $employee): LedgerEntry
    {
        $shift = $dto->shift;
        if (!$shift->isClosed()) {
            throw new LedgerEntryInvalidException('Начислить оплату можно только за закрытую смену');
        }
        if ($shift->getEmployee()->getId() !== $employee->getId()) {
            throw new LedgerEntryInvalidException('Смена принадлежит другому сотруднику');
        }

        return LedgerEntry::byShift($shift, $dto->amount, $dto->operationId);
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryCreationNotAllowedException
     */
    private function createPayout(LedgerEntrySaveDto $dto, Employee $employee, User $createdBy): LedgerEntry
    {
        if ($employee->getUser()->getId() !== $createdBy->getId()) {
            throw new LedgerEntryCreationNotAllowedException('Можно оформить выплату только себе');
        }

        if ($dto->amount > $employee->getBalance()) {
            throw new LedgerEntryInvalidException('Сумма выплаты превышает баланс сотрудника');
        }

        return LedgerEntry::manual(
            LedgerEntryType::PAYOUT,
            $employee,
            $dto->amount,
            $dto->comment,
            $dto->operationId,
            $createdBy,
        );
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryNotFoundException
     */
    private function createCorrection(
        LedgerEntrySaveDto $dto,
        Employee $employee,
        User $createdBy,
        LedgerEntryType $type,
    ): LedgerEntry {
        if ($dto->correctedEntry === null) {
            return LedgerEntry::manual(
                $type,
                $employee,
                $dto->amount,
                $dto->comment,
                $dto->operationId,
                $createdBy,
            );
        }

        $originalEntry = $this->getById($dto->correctedEntry->getId());
        if ($originalEntry->getEmployee()->getId() !== $employee->getId()) {
            throw new LedgerEntryInvalidException('Исходная запись принадлежит другому сотруднику');
        }

        if ($type->sign() === $originalEntry->getType()->sign()) {
            throw new LedgerEntryInvalidException('Привязанная корректировка должна уменьшать эффект исходной записи');
        }
        if (!$this->repository->canCorrectAmount($originalEntry, $dto->amount)) {
            throw new LedgerEntryInvalidException('Суммарная корректировка превышает сумму исходной записи');
        }

        return LedgerEntry::byCorrection(
            $originalEntry,
            $type,
            $dto->amount,
            $dto->comment,
            $dto->operationId,
            $createdBy,
        );
    }

    /**
     * @throws LedgerEntryInvalidException
     */
    private function validateDto(LedgerEntrySaveDto $dto): void
    {
        $violations = $this->validator->validate($dto);

        if (count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = $violation->getMessage();
            }
            throw new LedgerEntryInvalidException(implode('. ', $messages));
        }
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryTaskAlreadyRecordedException
     */
    public function accrueForTask(Task $task): void
    {
        $amount = $task->getEmployeePaySnapshot();
        if ($amount === 0) {
            return;
        }

        $dto = new LedgerEntrySaveDto();
        $dto->type = LedgerEntryType::TASK;
        $dto->task = $task;
        $dto->employee = $task->getShift()?->getEmployee();
        $dto->amount = $amount;
        /** @noinspection PhpUnhandledExceptionInspection */
        $this->create($dto);
    }

    /**
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryShiftAlreadyRecordedException
     */
    public function accrueForShift(Shift $shift): void
    {
        $dto = new LedgerEntrySaveDto();
        $dto->type = LedgerEntryType::SHIFT;
        $dto->shift = $shift;
        $dto->employee = $shift->getEmployee();
        /** @noinspection PhpUnhandledExceptionInspection */
        $this->create($dto);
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
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryOperationAlreadyRecordedException
     * @throws LedgerEntryShiftAlreadyRecordedException
     * @throws LedgerEntryTaskAlreadyRecordedException
     */
    private function record(LedgerEntry $entry): void
    {
        $change = $entry->getType()->sign() * $entry->getAmount();
        $balance = $entry->getEmployee()->getBalance();

        if (
            ($change > 0 && $balance > PHP_INT_MAX - $change)
            || ($change < 0 && $balance < PHP_INT_MIN - $change)
        ) {
            throw new LedgerEntryInvalidException('Итоговый баланс выходит за допустимый диапазон');
        }

        $entry->getEmployee()->applyLedgerAmount($change);
        try {
            $this->repository->save($entry);
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /** @throws LedgerEntryNotFoundException */
    public function getById(int $id): LedgerEntry
    {
        return $this->repository->find($id) ?? throw new LedgerEntryNotFoundException();
    }

    /**
     * @throws LedgerEntryNotFoundException
     * @throws EmployeeNotFoundException
     */
    public function getByIdForUser(int $id, User $user): LedgerEntry
    {
        return $this->getByIdForEmployee($id, $this->employeeService->getByUser($user));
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
        \DateTimeImmutable $day,
        ?int $entryId = null,
    ): WindowPage {
        return $this->repository->findPageByEmployee($employee, $page, $day, $entryId);
    }

    /** @throws EmployeeNotFoundException */
    public function getPageByUser(User $user, int $page): WindowPage
    {
        return $this->repository->findPageByEmployee($this->employeeService->getByUser($user), $page);
    }

    public function getBalanceDiscrepancies(): array
    {
        return $this->repository->findBalanceDiscrepancies();
    }

    private function mapUniqueViolation(
        UniqueConstraintViolationException $e,
    ): LedgerEntryOperationAlreadyRecordedException|LedgerEntryShiftAlreadyRecordedException|LedgerEntryTaskAlreadyRecordedException {
        /** @var LedgerEntryOperationAlreadyRecordedException|LedgerEntryShiftAlreadyRecordedException|LedgerEntryTaskAlreadyRecordedException $exception */
        $exception = UniqueViolationMapper::map($e, self::UNIQUE_EXCEPTIONS);

        return $exception;
    }
}
