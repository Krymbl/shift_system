<?php

declare(strict_types=1);

namespace App\Payroll\Security;

use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Organization\Security\EmployeeOwnershipPolicy;
use App\Organization\Service\EmployeeAssignmentService;
use App\Payroll\Enum\LedgerEntryType;

final readonly class LedgerEntryPolicy
{
    public function __construct(
        private EmployeeAssignmentService $employeeAssignmentService,
        private EmployeeOwnershipPolicy $ownership,
    ) {
    }

    public function canManage(User $actor): bool
    {
        return !$actor->isDeactivated()
            && ($actor->isAdmin() || $actor->isSuperAdmin());
    }

    public function canManageEmployeeLedger(User $actor, Employee $employee): bool
    {
        if (!$this->canManage($actor)) {
            return false;
        }

        return $actor->isSuperAdmin() || (
            $actor->getId() !== $employee->getUser()->getId()
            && $this->employeeAssignmentService->sharesActiveLocation($actor, $employee)
        );
    }

    public function canCreatePayout(User $actor): bool
    {
        return !$actor->isDeactivated() && $actor->isEmployee();
    }

    public function canCreate(User $actor, LedgerEntryType $type, Employee $employee): bool
    {
        return match ($type) {
            LedgerEntryType::PAYOUT => $this->ownership->isOwner($actor, $employee),
            LedgerEntryType::BONUS, LedgerEntryType::PENALTY,
            LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS =>
                $this->canManageEmployeeLedger($actor, $employee),
            LedgerEntryType::SHIFT, LedgerEntryType::TASK => false,
        };
    }
}
