<?php

declare(strict_types=1);

namespace App\Payroll\Service;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Organization\Entity\Employee;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntry\LedgerEntryShiftAlreadyRecordedException;
use App\Payroll\Exception\LedgerEntry\LedgerEntryTaskAlreadyRecordedException;
use App\Payroll\Exception\LedgerEntry\LedgerEntryNotFoundException;
use App\Payroll\Repository\LedgerEntryRepository;
use App\Shift\Entity\Shift;
use App\Payroll\Exception\LedgerEntry\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntry\LedgerEntryInvalidException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class LedgerEntryService
{
    private const array UNIQUE_EXCEPTIONS = [
        'ledger_entry_shift_uniq' => LedgerEntryShiftAlreadyRecordedException::class,
        'ledger_entry_task_uniq' => LedgerEntryTaskAlreadyRecordedException::class,
    ];

    public function __construct(
        private LedgerEntryRepository $repository,
        private EmployeeService $employeeService,
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryInvalidException
     */
    public function create(LedgerEntrySaveDto $dto, ?User $createdBy = null): LedgerEntry
    {
        $this->validateDto($dto);
        $this->ensureCanCreate($dto->type, $createdBy);

        return $this->entityManager->wrapInTransaction(function () use ($dto, $createdBy): LedgerEntry {

            $employee = $this->employeeService->getById(
                $dto->employee->getId(),
                withUser: false,
                lockMode: LockMode::PESSIMISTIC_WRITE
            );

            $entry = match ($dto->type) {
                LedgerEntryType::SHIFT => $this->createByShift($dto, $employee),
                LedgerEntryType::TASK => $this->createByTask($dto, $employee),
                LedgerEntryType::BONUS, LedgerEntryType::PENALTY =>
                    LedgerEntry::manual($dto->type, $employee, $dto->amount, $dto->comment, $createdBy),
                LedgerEntryType::PAYOUT => $this->createPayout($dto, $employee, $createdBy),
                LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS =>
                    $this->createCorrection($dto, $employee, $createdBy),
            };

            $this->record($entry);

            return $entry;
        });
    }

    /**
     * @throws LedgerEntryCreationNotAllowedException
     */
    private function ensureCanCreate(LedgerEntryType $type, ?User $createdBy): void
    {
        $roles = $createdBy?->getRoles() ?? [];
        $allowed = match ($type) {
            LedgerEntryType::PAYOUT => in_array(Role::EMPLOYEE->value, $roles, true),
            LedgerEntryType::BONUS, LedgerEntryType::PENALTY,
            LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS
                => in_array(Role::ADMIN->value, $roles, true),
            LedgerEntryType::SHIFT, LedgerEntryType::TASK => $createdBy === null,
        };

        if (!$allowed) {
            throw new LedgerEntryCreationNotAllowedException('Недостаточно прав для создания этого типа записи');
        }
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

        return LedgerEntry::byTask($task, $dto->amount, $employee);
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

        return LedgerEntry::byShift($shift, $dto->amount);
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryCreationNotAllowedException
     * @throws EmployeeFiredException
     */
    private function createPayout(LedgerEntrySaveDto $dto, Employee $employee, User $createdBy): LedgerEntry
    {
        if ($employee->getUser()->getId() !== $createdBy->getId()) {
            throw new LedgerEntryCreationNotAllowedException('Можно оформить выплату только себе');
        }

        $this->employeeService->ensureEmployed($employee);
        if ($dto->amount > $employee->getBalance()) {
            throw new LedgerEntryInvalidException('Сумма выплаты превышает баланс сотрудника');
        }

        return LedgerEntry::manual(LedgerEntryType::PAYOUT, $employee, $dto->amount, $dto->comment, $createdBy);
    }

    /**
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryNotFoundException
     * @throws EmployeeNotFoundException
     */
    private function createCorrection(LedgerEntrySaveDto $dto, Employee $employee, User $createdBy): LedgerEntry
    {
        if ($dto->correctedEntry === null) {
            return LedgerEntry::manual($dto->type, $employee, $dto->amount, $dto->comment, $createdBy);
        }

        $original = $this->getById($dto->correctedEntry->getId());
        if ($original->getEmployee()->getId() !== $employee->getId()) {
            throw new LedgerEntryInvalidException('Исходная запись принадлежит другому сотруднику');
        }

        return LedgerEntry::byCorrection($original, $dto->type, $dto->amount, $dto->comment, $createdBy);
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

    /** Вызывается в транзакции приёмки задачи. */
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
        $this->create($dto);
    }

    /** Вызывается в транзакции закрытия смены с рассчитанной суммой в копейках. */
    public function accrueForShift(Shift $shift, int $amount): void
    {
        if ($amount === 0) {
            return;
        }

        $dto = new LedgerEntrySaveDto();
        $dto->type = LedgerEntryType::SHIFT;
        $dto->shift = $shift;
        $dto->employee = $shift->getEmployee();
        $dto->amount = $amount;
        $this->create($dto);
    }

    /**
     * @throws \Throwable
     */
    private function record(LedgerEntry $entry): void
    {
        $entry->getEmployee()->applyLedgerAmount($entry->getType()->sign() * $entry->getAmount());
        try {
            $this->repository->save($entry);
        } catch (UniqueConstraintViolationException $e) {
            throw $this->mapUniqueViolation($e);
        }
    }

    /** @throws LedgerEntryNotFoundException
     * @throws EmployeeNotFoundException
     */
    public function getById(int $id, ?User $user = null): LedgerEntry
    {
        if ($user !== null) {
            $employee = $this->employeeService->getByUserId($user->getId());

            return $this->repository->findOneBy(['id' => $id, 'employee' => $employee])
                ?? throw new LedgerEntryNotFoundException();
        }

        return $this->repository->find($id) ?? throw new LedgerEntryNotFoundException();
    }

    /**
     * @return list<LedgerEntry>
     * @throws EmployeeNotFoundException
     */
    public function getAll(?User $user = null): array
    {
        if ($user !== null) {
            $employee = $this->employeeService->getByUserId($user->getId());

            return $this->repository->findBy(['employee' => $employee]);
        }
        return $this->repository->findAll();
    }

    private function mapUniqueViolation(UniqueConstraintViolationException $e): \Throwable
    {
        foreach (self::UNIQUE_EXCEPTIONS as $constraint => $exception) {
            if (str_contains(strtolower($e->getMessage()), $constraint)) {
                return new $exception($e);
            }
        }

        return $e;
    }
}
