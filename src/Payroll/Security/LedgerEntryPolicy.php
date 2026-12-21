<?php

declare(strict_types=1);

namespace App\Payroll\Security;

use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Organization\Service\EmployeeAssignmentService;
use App\Payroll\Enum\LedgerEntryType;

final readonly class LedgerEntryPolicy
{
    public function __construct(
        private EmployeeAssignmentService $employeeAssignmentService,
    ) {
    }

    public function canManage(User $actor): bool
    {
        return !$actor->isDeactivated()
            && ($actor->isAdmin() || $actor->isSuperAdmin());
    }

    public function canCreateForEmployee(User $actor, Employee $employee): bool
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($actor);

        return $locationIds === null || $this->employeeAssignmentService->hasEmployeeAtLocations($employee, $locationIds);
    }

    public function canCreate(?User $actor, LedgerEntryType $type): bool
    {
        if ($actor === null) {
            return in_array($type, [LedgerEntryType::SHIFT, LedgerEntryType::TASK], true);
        }

        return match ($type) {
            LedgerEntryType::PAYOUT => !$actor->isDeactivated()
                && $actor->isEmployee(),
            LedgerEntryType::BONUS, LedgerEntryType::PENALTY,
            LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS => $this->canManage($actor),
            LedgerEntryType::SHIFT, LedgerEntryType::TASK => false,
        };
    }
}
