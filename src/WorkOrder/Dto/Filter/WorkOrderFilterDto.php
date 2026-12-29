<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;
use App\WorkOrder\Enum\WorkOrderStatus;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class WorkOrderFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'createdAt' => 'Дата создания',
        'closedAt' => 'Дата закрытия',
        'paidAt' => 'Дата оплаты',
        'status' => 'Статус',
    ];

    public ?int $locationId = null;
    public ?int $workObjectId = null;
    public ?int $clientId = null;
    public ?WorkOrderStatus $status = null;
    public ?bool $paid = null;

    #[Assert\Callback]
    public function validatePayment(ExecutionContextInterface $context): void
    {
        if ($this->paid !== null && $this->status !== null && $this->status !== WorkOrderStatus::CLOSED) {
            $context->buildViolation('Для поиска по оплате выберите статус «Закрыт» или «Все».')
                ->atPath('paid')
                ->addViolation();
        }
    }
}
