<?php

declare(strict_types=1);

namespace App\Task\Dto;

use App\Task\Entity\Task;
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

    #[Assert\NotNull(message: 'Выберите точку', groups: ['create', 'edit'])]
    public ?int $locationId = null;
    public ?string $locationName = null;

    public ?int $workOrderId = null;

    public ?int $serviceTypeId = null;

    public ?string $serviceTypeName = null;

    public ?int $requiredPositionId = null;
    public ?string $requiredPositionName = null;

    #[Assert\PositiveOrZero(message: 'Количество часов не может быть отрицательным')]
    #[Assert\Expression('value * 60 + this.minutes <= 2147483647', message: 'Указана слишком большая длительность')]
    public ?int $hours = null;

    #[Assert\Range(notInRangeMessage: 'Укажите от 0 до 59 минут', min: 0, max: 59)]
    public ?int $minutes = null;

    public ?\DateTimeImmutable $deadlineAt = null;

    #[Assert\NotBlank(message: 'Оплата сотруднику обязательна')]
    #[Assert\PositiveOrZero(message: 'Оплата не может быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
    public ?int $employeePay = null;

    #[Assert\NotNull(message: 'Укажите цену для клиента', groups: ['order'])]
    #[Assert\When(
        expression: 'this.workOrderId == null',
        constraints: [new Assert\IsNull(message: 'У внутренней задачи нет цены для клиента')],
        groups: ['create'],
        otherwise: [new Assert\NotNull(message: 'Укажите цену для клиента')],
    )]
    #[Assert\PositiveOrZero(message: 'Цена не может быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
    public ?int $clientPrice = null;

    /** @var array<int, TaskChecklistItemSaveDto> */
    #[Assert\Valid]
    #[Assert\Unique(
        message: 'Позиции пунктов чек-листа не должны повторяться',
        normalizer: [self::class, 'checklistPosition'],
    )]
    public array $checklistItems = [];

    /** @var list<string> */
    #[Assert\All([new Assert\Regex(pattern: '/^[1-9][0-9]*$/D'), new Assert\NotBlank()])]
    public array $removedChecklistItemIds = [];

    public function getDurationMinutes(): ?int
    {
        $duration = ($this->hours ?? 0) * 60 + ($this->minutes ?? 0);

        return $duration === 0 ? null : $duration;
    }

    public static function checklistPosition(TaskChecklistItemSaveDto $item): ?int
    {
        return $item->position;
    }

    public static function fromTask(Task $task): self
    {
        $dto = new self();
        $dto->name = $task->getName();
        $dto->description = $task->getDescription();
        $dto->employeePay = $task->getEmployeePaySnapshot();
        $dto->clientPrice = $task->getClientPriceSnapshot();
        $dto->locationId = $task->getLocation()->getId();
        $dto->locationName = $task->getLocation()->getName();
        $dto->workOrderId = $task->getWorkOrder()?->getId();
        $serviceType = $task->getServiceType();
        $dto->serviceTypeId = $serviceType?->getId();
        $dto->serviceTypeName = $serviceType?->getName();
        $dto->requiredPositionId = $task->getRequiredPosition()?->getId();
        $dto->requiredPositionName = $task->getRequiredPosition()?->getName();
        $duration = $task->getDurationMinutes();
        if ($duration !== null) {
            $dto->hours = intdiv($duration, 60);
            $dto->minutes = $duration % 60;
        }
        $dto->deadlineAt = $task->getDeadlineAt();

        foreach ($task->getTaskChecklistItems() as $item) {
            $dto->checklistItems[] = TaskChecklistItemSaveDto::fromTaskChecklistItem($item);
        }

        return $dto;
    }
}
