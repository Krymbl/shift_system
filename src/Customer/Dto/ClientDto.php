<?php

declare(strict_types=1);

namespace App\Customer\Dto;

use App\Customer\Entity\Client;
use App\Identity\Enum\Gender;

final class ClientDto
{
    public int $id;
    public string $email;
    public string $phone;
    public bool $firstLoginPending;
    public ?\DateTimeImmutable $deactivatedAt;
    public int $activeObjectCount = 0;
    public string $lastName;
    public string $firstName;
    public string $fullName;
    public ?string $patronymic = null;
    public ?\DateTimeImmutable $birthday = null;
    public ?Gender $gender = null;
    public ?string $note = null;

    public static function fromClient(Client $client): self
    {
        $self = new self();
        $user = $client->getUser();

        $self->id = $client->getId();
        $self->note = $client->getNote();

        $self->email = $user->getEmail();
        $self->phone = $user->getPhone();
        $self->firstLoginPending = $user->isFirstLoginPending();
        $self->deactivatedAt = $user->getDeactivatedAt();
        $self->lastName = $user->getLastName();
        $self->firstName = $user->getFirstName();
        $self->fullName = $user->getFullName();
        $self->patronymic = $user->getPatronymic();
        $self->birthday = $user->getBirthday();
        $self->gender = $user->getGender();

        return $self;
    }
}
