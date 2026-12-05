<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\ServiceChecklistItem;
use App\Catalog\Entity\ServiceType;
use Symfony\Component\Validator\Constraints as Assert;

final class ServiceChecklistItemSaveDto
{
    #[Assert\NotBlank(message: 'Позиция обязательна')]
    #[Assert\Length(min: 0, minMessage: 'Позиция не может быть отрциательной')]
    public ?int $position = null;

    #[Assert\NotBlank(message: 'Текст обязателен')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Текст не меньше {{ limit }} символов',
        maxMessage: 'Текст не больше {{ limit }} символов',
    )]
    public ?string $text = null;

    public ?ServiceType $serviceType = null;

    public static function fromServiceChecklistItem(ServiceChecklistItem $serviceChecklistItem): self
    {
        $dto = new self();
        $dto->position = $serviceChecklistItem->getPosition();
        $dto->text = $serviceChecklistItem->getText();
        $dto->serviceType = $serviceChecklistItem->getServiceType();

        return $dto;
    }
}
