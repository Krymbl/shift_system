<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\ServiceType;
use App\Organization\Entity\Position;
use Symfony\Component\Validator\Constraints as Assert;

final class ServiceTypeSaveDto
{
    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Название не меньше {{ limit }} символов',
        maxMessage: 'Название не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\Length(max: 2000, maxMessage: 'Описание не больше {{ limit }} символов')]
    public ?string $description = null;

    public bool $internal = false;

    #[Assert\When(
        expression: 'this.internal == false',
        constraints: [
            new Assert\NotNull(message: 'Укажите цену для клиента'),
            new Assert\Positive(message: 'Цена должна быть больше нуля'),
        ],
    )]
    #[Assert\When(
        expression: 'this.internal == true',
        constraints: [new Assert\IsNull(message: 'У внутренней услуги нет цены для клиента')],
    )]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
    public ?int $clientPrice = null;

    #[Assert\NotBlank(message: 'Оплата сотруднику обязательна')]
    #[Assert\PositiveOrZero(message: 'Оплата не может быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
    public ?int $employeePay = null;

    #[Assert\NotBlank(message: 'Продолжительность услуги обязательна')]
    #[Assert\Positive(message: 'Длительность должна быть больше нуля')]
    #[Assert\LessThanOrEqual(600, message: 'Длительность не должна превышать {{ compared_value }} минут')]
    public ?int $durationMinutes = null;

    public ?Position $requiredPosition = null;

    /** @var ServiceChecklistItemSaveDto[] */
    #[Assert\Valid]
    #[Assert\Unique(
        message: 'Позиции пунктов чек-листа не должны повторяться',
        normalizer: [self::class, 'checklistPosition'],
    )]
    public array $checklistItems = [];

    /** @var list<string> */
    #[Assert\All([new Assert\Regex(pattern: '/^[1-9][0-9]*$/D'), new Assert\NotBlank()])]
    public array $removedChecklistItemIds = [];

    public static function checklistPosition(ServiceChecklistItemSaveDto $item): ?int
    {
        return $item->position;
    }

    /** @return list<ServiceChecklistItemSaveDto> */
    public function getChecklistItemsInPositionOrder(): array
    {
        $items = $this->checklistItems;
        usort(
            $items,
            static fn (ServiceChecklistItemSaveDto $left, ServiceChecklistItemSaveDto $right): int =>
                $left->position <=> $right->position
        );

        return $items;
    }

    public static function fromServiceType(ServiceType $serviceType): self
    {
        $dto = new self();
        $dto->name = $serviceType->getName();
        $dto->description = $serviceType->getDescription();
        $dto->internal = $serviceType->isInternal();
        $dto->clientPrice = $serviceType->getClientPrice();
        $dto->employeePay = $serviceType->getEmployeePay();
        $dto->durationMinutes = $serviceType->getDurationMinutes();
        $dto->requiredPosition = $serviceType->getRequiredPosition();

        foreach ($serviceType->getServiceChecklistItems() as $item) {
            $dto->checklistItems[] = ServiceChecklistItemSaveDto::fromServiceChecklistItem($item);
        }

        return $dto;
    }
}
