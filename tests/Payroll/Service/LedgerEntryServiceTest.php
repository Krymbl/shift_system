<?php

declare(strict_types=1);

namespace App\Tests\Payroll\Service;

use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryOperationAlreadyRecordedException;
use App\Payroll\Repository\LedgerEntryRepository;
use App\Payroll\Security\LedgerEntryPolicy;
use App\Payroll\Service\LedgerEntryService;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use App\Task\Enum\TaskStatus;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class LedgerEntryServiceTest extends TestCase
{
    private LedgerEntryService $service;
    private LedgerEntryRepository&MockObject $repository;
    private LedgerEntryPolicy&Stub $policy;
    private Employee $employee;
    private User $actor;

    protected function setUp(): void
    {
        $this->actor = self::createStub(User::class);
        $this->employee = new Employee($this->actor, new \DateTimeImmutable('2026-01-01'));
        new \ReflectionProperty(Employee::class, 'id')->setValue($this->employee, 1);

        $employees = self::createConfiguredStub(EmployeeService::class, ['getById' => $this->employee]);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work) => $work());

        $this->repository = $this->createMock(LedgerEntryRepository::class);
        $this->policy = self::createStub(LedgerEntryPolicy::class);
        $this->service = new LedgerEntryService($this->repository, $this->policy, $employees, $manager);
    }

    #[TestWith([3600, 60000, 60000])]
    #[TestWith([1800, 60000, 30000])]
    #[TestWith([5400, 60000, 90000])]
    #[TestWith([60, 10000, 167])]
    #[TestWith([60, 30, 1])]
    #[TestWith([59, 60000, 0])]
    #[TestWith([3600, 0, 0])]
    #[TestWith([0, 60000, 0])]
    public function testShiftAmount(int $seconds, int $rate, int $amount): void
    {
        $start = new \DateTimeImmutable('2026-01-01 09:00:00 UTC');
        $shift = self::createConfiguredStub(Shift::class, [
            'isClosed' => true,
            'getOpenedAt' => $start,
            'getClosedAt' => $start->modify("+$seconds seconds"),
            'getHourlyRate' => $rate,
            'getEmployee' => $this->employee,
        ]);

        $this->repository->expects($amount > 0 ? $this->once() : $this->never())->method('save');

        $this->service->accrueForShift($shift);
        self::assertSame($amount, $this->employee->getBalance());
    }

    public function testOpenShiftIsRejected(): void
    {
        $shift = self::createStub(Shift::class);
        $shift->method('isClosed')->willReturn(false);
        $this->repository->expects($this->never())->method('save');
        $this->expectException(LedgerEntryInvalidException::class);
        $this->service->accrueForShift($shift);
    }

    #[TestWith([12345])]
    #[TestWith([0])]
    public function testAcceptedTaskAmount(int $amount): void
    {
        $task = self::createConfiguredStub(Task::class, [
            'getStatus' => TaskStatus::ACCEPTED,
            'getEmployeePaySnapshot' => $amount,
            'getShift' => self::createConfiguredStub(Shift::class, ['getEmployee' => $this->employee]),
        ]);
        $this->repository->expects($amount > 0 ? $this->once() : $this->never())->method('save');

        $this->service->accrueForTask($task);
        self::assertSame($amount, $this->employee->getBalance());
    }

    #[TestWith([TaskStatus::SUBMITTED, 'Начислить оплату можно только за принятую задачу'])]
    #[TestWith([TaskStatus::ACCEPTED, 'У задачи отсутствует смена'])]
    public function testInvalidTaskIsRejected(TaskStatus $status, string $message): void
    {
        $task = self::createConfiguredStub(Task::class, [
            'getStatus' => $status,
            'getEmployeePaySnapshot' => 100,
            'getShift' => null,
        ]);

        $this->expectException(LedgerEntryInvalidException::class);
        $this->expectExceptionMessageIs($message);
        $this->repository->expects($this->never())->method('save');
        $this->service->accrueForTask($task);
    }

    #[TestWith([LedgerEntryType::BONUS, 200])]
    #[TestWith([LedgerEntryType::PENALTY, 0])]
    #[TestWith([LedgerEntryType::PAYOUT, 0])]
    #[TestWith([LedgerEntryType::CORRECTION_PLUS, 200])]
    #[TestWith([LedgerEntryType::CORRECTION_MINUS, 0])]
    public function testManualBalance(LedgerEntryType $type, int $balance): void
    {
        $this->employee->applyLedgerAmount(100);
        $dto = $this->manual($type);
        $this->repository->expects($this->once())->method('save');
        $entry = $this->service->createManual($dto, $this->actor);

        self::assertSame($balance, $this->employee->getBalance());
        self::assertSame($dto->operationId, $entry->getOperationId());
        self::assertSame($this->actor, $entry->getCreatedBy());
    }

    public function testPayoutCannotExceedBalance(): void
    {
        $this->employee->applyLedgerAmount(99);
        $this->repository->expects($this->never())->method('save');
        $this->expectException(LedgerEntryInvalidException::class);
        $this->service->createManual($this->manual(LedgerEntryType::PAYOUT), $this->actor);
    }

    public function testDuplicateOperationIsRejected(): void
    {
        $dto = $this->manual(LedgerEntryType::BONUS);
        $this->repository->method('count')->willReturn(1);
        $this->repository->expects($this->never())->method('save');
        $this->expectException(LedgerEntryOperationAlreadyRecordedException::class);
        $this->service->createManual($dto, $this->actor);
    }

    public function testDeniedOperationIsRejected(): void
    {
        $this->repository->expects($this->never())->method('save');
        $this->expectException(LedgerEntryCreationNotAllowedException::class);
        $this->service->createManual($this->manual(LedgerEntryType::BONUS, false), $this->actor);
    }

    public function testCorrectionCannotExceedRemainder(): void
    {
        $dto = $this->manual(LedgerEntryType::CORRECTION_MINUS);
        $dto->correctedEntry = LedgerEntry::manual(
            LedgerEntryType::BONUS,
            $this->employee,
            150,
            'Премия',
            LedgerEntry::generateOperationId(),
            $this->actor,
        );
        $this->repository->method('canCorrectAmount')->willReturn(false);
        $this->repository->expects($this->never())->method('save');
        $this->expectException(LedgerEntryInvalidException::class);
        $this->expectExceptionMessageIs('Суммарная корректировка превышает сумму исходной записи');
        $this->service->createManual($dto, $this->actor);
    }

    private function manual(LedgerEntryType $type, bool $allowed = true): LedgerEntrySaveDto
    {
        $this->policy->method('canCreate')->willReturn($allowed);
        $dto = new LedgerEntrySaveDto();
        $dto->type = $type;
        $dto->amount = 100;
        $dto->employeeId = 1;
        $dto->comment = 'Основание';

        return $dto;
    }
}
