<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Identity\Enum\Gender;
use App\Identity\Enum\Role;
use App\Organization\Entity\Employee;

final class EmployeeDto
{
    public int $id;
    public bool $administrator;
    public string $email;
    public string $phone;
    public string $lastName;
    public string $firstName;
    public ?string $patronymic = null;
    public ?\DateTimeImmutable $birthday = null;
    public ?Gender $gender = null;
    public int $balance;
    public \DateTimeImmutable $hiredAt;
    public ?\DateTimeImmutable $firedAt = null;

    public static function fromEmployee(Employee $employee): self
    {
        $self = new self();

        $user = $employee->getUser();
        $self->administrator = in_array(Role::ADMIN->value, $user->getRoles(), true);
        $self->email = $user->getEmail();
        $self->phone = $user->getPhone();
        $self->lastName = $user->getLastName();
        $self->firstName = $user->getFirstName();
        $self->patronymic = $user->getPatronymic();
        $self->birthday = $user->getBirthday();
        $self->gender = $user->getGender();

        $self->id = $employee->getId();
        $self->balance = $employee->getBalance();
        $self->hiredAt = $employee->getHiredAt();
        $self->firedAt = $employee->getFiredAt();

        return $self;
    }
}
