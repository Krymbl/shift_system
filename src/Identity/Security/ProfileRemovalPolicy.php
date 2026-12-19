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

        if ($actor->isSuperAdmin()) {
            return true;
        }

        return $actor->isAdmin()
            && !$account->isSuperAdmin()
            && !$account->isAdmin()
            && $account->hasRole($role);
    }
}
