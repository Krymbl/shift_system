<?php

declare(strict_types=1);

namespace App\Organization\Security;

use App\Identity\Entity\User;
use App\Identity\Security\UserManagementPolicy;
use App\Organization\Entity\Employee;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class EmployeeManagementPolicy
{
    public function __construct(
        private UserManagementPolicy $managementPolicy,
        #[Autowire(lazy: true)]
        private EmployeeAssignmentService $employeeAssignmentService,
    ) {
    }

    public function canFire(User $actor, Employee $employee): bool
    {
        $account = $employee->getUser();
        if ($actor->getId() === $account->getId() || !$this->managementPolicy->canManage($actor, $account)) {
            return false;
        }
        if ($actor->isSuperAdmin()) {
            return true;
        }

        $actorLocationIds = $this->employeeAssignmentService->getActiveLocationIdsByUser($actor);
        $employeeLocationIds = $this->employeeAssignmentService->getActiveLocationIdsByUser($account);

        return $employeeLocationIds !== [] && array_diff($employeeLocationIds, $actorLocationIds) === [];
    }

    public function canReinstate(User $actor, Employee $employee): bool
    {
        $account = $employee->getUser();

        return $employee->isFired()
            && !$account->isDeactivated()
            && $actor->getId() !== $account->getId()
            && $this->managementPolicy->canManage($actor, $account);
    }

    public function canManageAssignments(User $actor, Employee $employee): bool
    {
        return $this->managementPolicy->canManage($actor, $employee->getUser());
    }

    public function canEndAssignment(User $actor, Employee $employee): bool
    {
        return $this->canManageAssignments($actor, $employee)
            || (!$actor->isDeactivated() && $actor->isAdmin() && $actor->getId() === $employee->getUser()->getId());
    }
}
