<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Identity\Entity\User;
use App\Identity\Enum\Gender;

final class UserDto
{
    public int $id;
    public string $email;
    public string $phone;
    public array $roles;
    public bool $firstLoginPending;
    public string $lastName;
    public string $firstName;
    public string $fullName;
    public ?string $patronymic = null;
    public ?\DateTimeImmutable $birthday = null;
    public ?Gender $gender = null;
    public ?\DateTimeImmutable $deactivatedAt = null;

    public static function fromUser(User $user): self
    {
        $self = new self();
        $self->id = $user->getId();
        $self->email = $user->getEmail();
        $self->phone = $user->getPhone();
        $self->firstLoginPending = $user->isFirstLoginPending();
        $self->roles = $user->getRoles();
        $self->lastName = $user->getLastName();
        $self->firstName = $user->getFirstName();
        $self->fullName = $user->getFullName();
        $self->patronymic = $user->getPatronymic();
        $self->birthday = $user->getBirthday();
        $self->gender = $user->getGender();
        $self->deactivatedAt = $user->getDeactivatedAt();

        return $self;
    }
}
