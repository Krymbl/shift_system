<?php

declare(strict_types=1);

namespace App\Payroll\Security;

use App\Identity\Entity\User;
use App\Payroll\Enum\LedgerEntryType;

final readonly class LedgerEntryPolicy
{
    public function canManage(User $actor): bool
    {
        return !$actor->isDeactivated()
            && ($actor->isAdmin() || $actor->isSuperAdmin());
    }

    public function canCreate(User $actor, LedgerEntryType $type): bool
    {
        return match ($type) {
            LedgerEntryType::PAYOUT => !$actor->isDeactivated()
                && $actor->isEmployee(),
            LedgerEntryType::BONUS, LedgerEntryType::PENALTY,
            LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS => $this->canManage($actor),
            LedgerEntryType::SHIFT, LedgerEntryType::TASK => false,
        };
    }
}
