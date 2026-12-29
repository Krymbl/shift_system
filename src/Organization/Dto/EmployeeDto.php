<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Organization\Entity\Employee;

final class EmployeeDto
{
    public int $id;
    public bool $administrator;
    public string $email;
    public string $phone;
    public string $lastName;
    public string $firstName;
    public string $fullName;
    public \DateTimeImmutable $hiredAt;
    public ?\DateTimeImmutable $firedAt = null;

    public static function fromEmployee(Employee $employee): self
    {
        $self = new self();

        $user = $employee->getUser();
        $self->administrator = $user->isAdmin();
        $self->email = $user->getEmail();
        $self->phone = $user->getPhone();
        $self->lastName = $user->getLastName();
        $self->firstName = $user->getFirstName();
        $self->fullName = $user->getFullName();

        $self->id = $employee->getId();
        $self->hiredAt = $employee->getHiredAt();
        $self->firedAt = $employee->getFiredAt();

        return $self;
    }
}
