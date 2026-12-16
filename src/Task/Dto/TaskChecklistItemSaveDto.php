<?php

declare(strict_types=1);

namespace App\Task\Dto;

use App\Task\Entity\TaskChecklistItem;
use Symfony\Component\Validator\Constraints as Assert;

final class TaskChecklistItemSaveDto
{
    #[Assert\Regex(pattern: '/^[1-9][0-9]*$/D', message: 'Некорректный ID пункта')]
    public ?string $id = null;

    #[Assert\NotNull(message: 'Позиция обязательна')]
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

    public static function fromTaskChecklistItem(TaskChecklistItem $taskChecklistItem): self
    {
        $dto = new self();
        $id = $taskChecklistItem->getId();
        $dto->id = $id === null ? null : (string) $id;
        $dto->position = $taskChecklistItem->getPosition();
        $dto->text = $taskChecklistItem->getText();

        return $dto;
    }
}
