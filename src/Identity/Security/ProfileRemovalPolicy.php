<?php

declare(strict_types=1);

namespace App\Identity\Security;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;

final readonly class ProfileRemovalPolicy
{
    public function canRemove(User $actor, User $account, Role $role): bool
    {
        $isSuperAdmin = $actor->isSuperAdmin();

        return !$actor->isDeactivated()
            && $actor->getId() !== $account->getId()
            && ($isSuperAdmin || $actor->isAdmin())
            && $this->isRemovable($account, $role, $isSuperAdmin);
    }

    public function isRemovable(User $account, Role $role, bool $bySuperAdmin): bool
    {
        if (!$account->isFirstLoginPending()) {
            return false;
        }

        return $bySuperAdmin || (
            !$account->isSuperAdmin()
            && !$account->isAdmin()
            && $account->hasRole($role)
        );
    }
}
