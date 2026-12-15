<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\ServiceChecklistItem;
use Symfony\Component\Validator\Constraints as Assert;

final class ServiceChecklistItemSaveDto
{
    #[Assert\Regex(pattern: '/^[1-9][0-9]*$/D', message: 'Некорректный ID пункта')]
    public ?string $id = null;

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
        $id = $serviceChecklistItem->getId();
        $dto->id = $id === null ? null : (string) $id;
        $dto->position = $serviceChecklistItem->getPosition();
        $dto->text = $serviceChecklistItem->getText();

        return $dto;
    }
}
