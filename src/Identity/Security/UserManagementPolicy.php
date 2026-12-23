<?php

declare(strict_types=1);

namespace App\Identity\Security;

use App\Identity\Entity\User;
use App\Organization\Service\EmployeeService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class UserManagementPolicy
{
    public function __construct(
        #[Autowire(lazy: true)]
        private EmployeeService $employeeService,
    ) {
    }

    public function canManage(User $actor, User $account): bool
    {
        return !$actor->isDeactivated() && (
            $actor->isSuperAdmin()
            || ($actor->isAdmin() && !$account->isAdmin() && !$account->isSuperAdmin())
        );
    }

    public function canEdit(User $actor, User $account): bool
    {
        if ($account->isDeactivated()) {
            return false;
        }

        return $actor->getId() === $account->getId()
            ? !$actor->isDeactivated()
            : $this->canManage($actor, $account);
    }

    public function canDeleteProfile(User $actor, User $account): bool
    {
        return $actor->getId() !== $account->getId()
            && $account->isFirstLoginPending()
            && $this->canManage($actor, $account);
    }

    public function canDeleteAccount(User $actor, User $account): bool
    {
        return $this->canDeleteProfile($actor, $account) && !$account->hasProfiles();
    }

    public function canActivate(User $actor, User $account): bool
    {
        return $actor->isSuperAdmin()
            && !$actor->isDeactivated()
            && $account->isDeactivated();
    }

    public function canDeactivate(User $actor, User $account): bool
    {
        return $actor->isSuperAdmin()
            && !$actor->isDeactivated()
            && !$account->isDeactivated()
            && $actor->getId() !== $account->getId()
            && !$this->employeeService->hasActiveEmployment($account);
    }

    public function canIssueFirstLoginCode(User $actor, User $account): bool
    {
        return $this->canManage($actor, $account)
            && !$account->isDeactivated()
            && $account->isFirstLoginPending();
    }

    public function canLinkEmployee(User $actor, User $account): bool
    {
        return $this->canManage($actor, $account)
            && !$account->isDeactivated()
            && !$account->isEmployee();
    }

    public function canLinkClient(User $actor, User $account): bool
    {
        return $this->canManage($actor, $account)
            && !$account->isDeactivated()
            && !$account->isClient();
    }
}
