<?php

declare(strict_types=1);

namespace App\Task\Dto;

use App\Catalog\Entity\ServiceType;
use App\Organization\Entity\Location;
use App\Organization\Entity\Position;
use App\Task\Entity\Task;
use App\WorkOrder\Entity\WorkOrder;
use Symfony\Component\Validator\Constraints as Assert;

final class TaskSaveDto
{
    #[Assert\NotBlank(message: 'Название задачи обязательно')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Название не должно быть короче {{ limit }} символов',
        maxMessage: 'Название не должно быть длиннее {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\Length(
        max: 2000,
        maxMessage: 'Описание не должно быть длиннее {{ limit }} символов',
    )]
    public ?string $description = null;

    #[Assert\NotNull(message: 'Выберите точку')]
    public ?Location $location = null;

    public ?WorkOrder $workOrder = null;

    public ?ServiceType $serviceType = null;

    public ?Position $requiredPosition = null;

    public ?\DateTimeImmutable $deadlineAt = null;

    #[Assert\NotBlank(message: 'Оплата сотруднику обязательна')]
    #[Assert\PositiveOrZero(message: 'Оплата не может быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
    public ?int $employeePay = null;

    #[Assert\When(
        expression: 'this.workOrder == null',
        constraints: [new Assert\IsNull(message: 'У внутренней задачи нет цены для клиента')],
        groups: ['create'],
        otherwise: [new Assert\NotNull(message: 'Укажите цену для клиента')],
    )]
    #[Assert\PositiveOrZero(message: 'Цена не может быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
    public ?int $clientPrice = null;

    /** @var list<TaskChecklistItemSaveDto> */
    #[Assert\Valid]
    #[Assert\Unique(
        message: 'Позиции пунктов чек-листа не должны повторяться',
        normalizer: [self::class, 'checklistPosition'],
    )]
    public array $checklistItems = [];

    /** @var list<string> */
    #[Assert\All([new Assert\Regex(pattern: '/^[1-9][0-9]*$/D'), new Assert\NotBlank()])]
    public array $removedChecklistItemIds = [];

    public static function checklistPosition(TaskChecklistItemSaveDto $item): ?int
    {
        return $item->position;
    }

    /** @return list<TaskChecklistItemSaveDto> */
    public function getChecklistItemsInPositionOrder(): array
    {
        $items = $this->checklistItems;
        usort(
            $items,
            static fn (TaskChecklistItemSaveDto $left, TaskChecklistItemSaveDto $right): int =>
                $left->position <=> $right->position
        );

        return $items;
    }

    public static function fromTask(Task $task): self
    {
        $dto = new self();
        $dto->name = $task->getName();
        $dto->description = $task->getDescription();
        $dto->employeePay = $task->getEmployeePaySnapshot();
        $dto->clientPrice = $task->getClientPriceSnapshot();
        $dto->location = $task->getLocation();
        $dto->workOrder = $task->getWorkOrder();
        $dto->serviceType = $task->getServiceType();
        $dto->requiredPosition = $task->getRequiredPosition();
        $dto->deadlineAt = $task->getDeadlineAt();

        foreach ($task->getTaskChecklistItems() as $item) {
            $dto->checklistItems[] = TaskChecklistItemSaveDto::fromTaskChecklistItem($item);
        }

        return $dto;
    }
}
