<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Organization\Entity\Position;
use Symfony\Component\Validator\Constraints as Assert;

final class PositionSaveDto
{
    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Название должно содержать не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    public static function fromPosition(Position $position): self
    {
        $self = new self();
        $self->name = $position->getName();

        return $self;
    }
}
