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
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 руб.')]
    public ?int $employeePay = null;

    #[Assert\PositiveOrZero(message: 'Цена не может быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 руб.')]
    public ?int $clientPrice = null;

    /** @var list<TaskChecklistItemSaveDto> */
    #[Assert\Valid]
    public array $checklistItems = [];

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
