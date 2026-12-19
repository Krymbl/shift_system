<?php

declare(strict_types=1);

namespace App\Organization\Voter;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Identity\Security\ProfileRemovalPolicy;
use App\Organization\Entity\Employee;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Employee> */
final class EmployeeVoter extends Voter
{
    public const string MANAGE = 'employee_manage';
    public const string DELETE = 'employee_delete';

    public function __construct(
        private readonly EmployeeAssignmentService $assignments,
        private readonly ProfileRemovalPolicy $removalPolicy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Employee && in_array($attribute, [self::MANAGE, self::DELETE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }

        if ($attribute === self::DELETE) {
            return $this->removalPolicy->canRemove($actor, $subject->getUser(), Role::EMPLOYEE);
        }

        $locations = $this->assignments->getAccessibleLocationIds($actor);

        return $locations === null
            || ($locations !== [] && $this->assignments->hasEmployeeAtLocations($subject, $locations));
    }
}
