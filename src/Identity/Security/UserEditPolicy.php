<?php

declare(strict_types=1);

namespace App\Identity\Security;

use App\Identity\Entity\User;

final class UserEditPolicy
{
    public function canEdit(User $actor, User $account): bool
    {
        if ($actor->isDeactivated() || $account->isDeactivated()) {
            return false;
        }

        return $actor->getId() === $account->getId()
            || $actor->isSuperAdmin()
            || ($actor->isAdmin() && !$account->isAdmin() && !$account->isSuperAdmin());
    }
}
