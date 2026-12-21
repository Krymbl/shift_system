<?php

declare(strict_types=1);

namespace App\Customer\Dto;

use App\Customer\Entity\Client;
use App\Identity\Dto\UserSaveDto;
use Symfony\Component\Validator\Constraints as Assert;

final class ClientSaveDto
{
    #[Assert\NotBlank(message: 'Пользователь обязателен', groups: ['create'])]
    #[Assert\Valid]
    public ?UserSaveDto $user = null;

    #[Assert\Length(
        max: 1000,
        maxMessage: 'Заметка должна содержать не более {{ limit }} символов',
    )]
    public ?string $note = null;

    public static function fromClient(Client $client, bool $canEditUser): self
    {
        $self = new self();
        $self->user = $canEditUser ? UserSaveDto::fromUser($client->getUser()) : null;
        $self->note = $client->getNote();

        return $self;
    }
}
