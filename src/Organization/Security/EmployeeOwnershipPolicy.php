<?php

declare(strict_types=1);

namespace App\Organization\Security;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Organization\Entity\Employee;

final readonly class EmployeeOwnershipPolicy
{
    public function isOwner(User $actor, ?Employee $employee): bool
    {
        return !$actor->isDeactivated()
            && in_array(Role::EMPLOYEE->value, $actor->getRoles(), true)
            && $actor->getId() !== null
            && $employee?->getUser()->getId() === $actor->getId();
    }
}
