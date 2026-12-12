<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\ServiceChecklistItem;
use Symfony\Component\Validator\Constraints as Assert;

final class ServiceChecklistItemSaveDto
{
    #[Assert\Positive(message: 'ID пункта должен быть больше нуля')]
    public ?int $id = null;

    #[Assert\NotNull(message: 'Укажите позицию пункта')]
    #[Assert\Positive(message: 'Позиция должна быть больше нуля')]
    public ?int $position = null;

    #[Assert\NotBlank(message: 'Текст обязателен')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Текст не меньше {{ limit }} символов',
        maxMessage: 'Текст не больше {{ limit }} символов',
    )]
    public ?string $text = null;

    public static function fromServiceChecklistItem(ServiceChecklistItem $serviceChecklistItem): self
    {
        $dto = new self();
        $dto->id = $serviceChecklistItem->getId();
        $dto->position = $serviceChecklistItem->getPosition();
        $dto->text = $serviceChecklistItem->getText();

        return $dto;
    }
}
