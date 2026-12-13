<?php

declare(strict_types=1);

namespace App\Identity\Security;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;

final readonly class ProfileRemovalPolicy
{
    public function canRemove(User $actor, User $account, Role $role): bool
    {
        if (
            $actor->isDeactivated()
            || $actor->getId() === $account->getId()
            || !$account->isFirstLoginPending()
        ) {
            return false;
        }

        if (in_array(Role::SUPER_ADMIN->value, $actor->getRoles(), true)) {
            return true;
        }

        return in_array(Role::ADMIN->value, $actor->getRoles(), true)
            && !in_array(Role::SUPER_ADMIN->value, $account->getRoles(), true)
            && !in_array(Role::ADMIN->value, $account->getRoles(), true)
            && in_array($role->value, $account->getRoles(), true);
    }
}
