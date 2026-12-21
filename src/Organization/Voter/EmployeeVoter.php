<?php

declare(strict_types=1);

namespace App\Organization\Voter;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Security\ProfileRemovalPolicy;
use App\Organization\Entity\Employee;
use App\Organization\Security\EmployeeDismissalPolicy;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Employee> */
final class EmployeeVoter extends Voter
{
    public const string FIRE = 'employee_fire';
    public const string MANAGE = 'employee_manage';
    public const string DELETE = 'employee_delete';

    public function __construct(
        private readonly EmployeeDismissalPolicy $dismissalPolicy,
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        private readonly ProfileRemovalPolicy $removalPolicy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Employee && in_array($attribute, [self::MANAGE, self::DELETE, self::FIRE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User) {
            return false;
        }

        if ($attribute === self::FIRE) {
            return !$subject->isFired() && $this->dismissalPolicy->canFire($actor, $subject);
        }

        if ($attribute === self::DELETE) {
            return $this->removalPolicy->canRemove($actor, $subject->getUser(), Role::EMPLOYEE);
        }

        $locations = $this->employeeAssignmentService->getAccessibleLocationIds($actor);

        return $locations === null || $this->employeeAssignmentService->hasEmployeeAtLocations($subject, $locations);
    }
}
