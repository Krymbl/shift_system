<?php

declare(strict_types=1);

namespace App\Organization\Voter;

use App\Identity\Entity\User;
use App\Identity\Security\UserManagementPolicy;
use App\Organization\Entity\Employee;
use App\Organization\Security\EmployeeManagementPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Employee> */
final class EmployeeVoter extends Voter
{
    public const string MANAGE_ASSIGNMENTS = 'employee_manage_assignments';
    public const string END_ASSIGNMENT = 'employee_end_assignment';
    public const string FIRE = 'employee_fire';
    public const string REINSTATE = 'employee_reinstate';
    public const string DELETE = 'employee_delete';

    public function __construct(
        private readonly EmployeeManagementPolicy $employeePolicy,
        private readonly UserManagementPolicy $managementPolicy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Employee
            && in_array($attribute, [
                self::REINSTATE,
                self::DELETE,
                self::FIRE,
                self::MANAGE_ASSIGNMENTS,
                self::END_ASSIGNMENT,
            ], true);
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $actor = $token->getUser();
        if (!$actor instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::FIRE => !$subject->isFired() && $this->employeePolicy->canFire($actor, $subject),
            self::REINSTATE => $this->employeePolicy->canReinstate($actor, $subject),
            self::DELETE => $this->managementPolicy->canDeleteProfile($actor, $subject->getUser()),
            self::MANAGE_ASSIGNMENTS => $this->employeePolicy->canManageAssignments($actor, $subject),
            self::END_ASSIGNMENT => $this->employeePolicy->canEndAssignment($actor, $subject),
        };
    }
}
