<?php

declare(strict_types=1);

namespace App\Payroll\Security;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Payroll\Enum\LedgerEntryType;

final readonly class LedgerEntryPolicy
{
    public function canManage(User $actor): bool
    {
        return !$actor->isDeactivated()
            && (in_array(Role::ADMIN->value, $actor->getRoles(), true)
                || in_array(Role::SUPER_ADMIN->value, $actor->getRoles(), true));
    }

    public function canCreate(User $actor, LedgerEntryType $type): bool
    {
        return match ($type) {
            LedgerEntryType::PAYOUT => !$actor->isDeactivated()
                && in_array(Role::EMPLOYEE->value, $actor->getRoles(), true),
            LedgerEntryType::BONUS, LedgerEntryType::PENALTY,
            LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS => $this->canManage($actor),
            LedgerEntryType::SHIFT, LedgerEntryType::TASK => false,
        };
    }
}
