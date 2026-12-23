<?php

declare(strict_types=1);

namespace App\Payroll\Dto;

use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use Symfony\Component\Validator\Constraints as Assert;

final class LedgerEntrySaveDto
{
    public function __construct()
    {
        $this->operationId = LedgerEntry::generateOperationId();
    }

    #[Assert\NotBlank(message: 'Обновите форму операции')]
    #[Assert\Regex(pattern: '/^[a-f0-9]{32}$/D', message: 'Некорректный идентификатор операции')]
    public ?string $operationId = null;

    #[Assert\NotNull(message: 'Укажите сумму')]
    #[Assert\Positive(message: 'Сумма должна быть больше нуля')]
    public ?int $amount = null;

    #[Assert\NotNull(message: 'Выберите тип записи')]
    public ?LedgerEntryType $type = null;

    #[Assert\NotBlank(message: 'Укажите основание записи')]
    public ?string $comment = null {
        set => $value === null ? null : trim($value);
    }

    #[Assert\NotNull(message: 'Выберите сотрудника')]
    public ?int $employeeId = null;

    #[Assert\When(
        expression: 'this.type != null and this.type.value not in ["correction_plus", "correction_minus"]',
        constraints: [new Assert\IsNull(message: 'Исправляемую запись можно указать только для корректировки')],
    )]
    public ?LedgerEntry $correctedEntry = null;
}
