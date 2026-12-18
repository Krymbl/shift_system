<?php

declare(strict_types=1);

namespace App\Payroll\Dto;

use App\Organization\Entity\Employee;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use App\Shift\Entity\Shift;
use App\Task\Entity\Task;
use Symfony\Component\Validator\Constraints as Assert;

final class LedgerEntrySaveDto
{
    #[Assert\When(
        expression: 'this.type != null and this.type.value not in ["shift", "task"]',
        constraints: [new Assert\NotBlank(message: 'Обновите форму операции')],
    )]
    #[Assert\Regex(pattern: '/^[a-f0-9]{32}$/D', message: 'Некорректный идентификатор операции')]
    public ?string $operationId = null;

    #[Assert\NotNull(message: 'Укажите сумму')]
    #[Assert\Positive(message: 'Сумма должна быть больше нуля')]
    public ?int $amount = null;

    #[Assert\NotNull(message: 'Выберите тип записи')]
    public ?LedgerEntryType $type = null;

    #[Assert\When(
        expression: 'this.type != null and this.type.value not in ["shift", "task"]',
        constraints: [new Assert\NotBlank(message: 'Укажите основание записи', normalizer: 'trim')],
    )]
    public ?string $comment = null {
        set => $value === null ? null : trim($value);
    }

    #[Assert\NotNull(message: 'Выберите сотрудника')]
    public ?Employee $employee = null;

    #[Assert\When(
        expression: 'this.type?.value == "shift"',
        constraints: [new Assert\NotNull(message: 'Выберите смену для почасового начисления')],
        otherwise: [new Assert\IsNull(message: 'Смену можно указать только для почасового начисления')],
    )]
    public ?Shift $shift = null;

    #[Assert\When(
        expression: 'this.type?.value == "task"',
        constraints: [new Assert\NotNull(message: 'Выберите задачу для начисления за работу')],
        otherwise: [new Assert\IsNull(message: 'Задачу можно указать только для начисления за работу')],
    )]
    public ?Task $task = null;

    #[Assert\When(
        expression: 'this.type != null and this.type.value not in ["correction_plus", "correction_minus"]',
        constraints: [new Assert\IsNull(message: 'Исправляемую запись можно указать только для корректировки')],
    )]
    public ?LedgerEntry $correctedEntry = null;
}
