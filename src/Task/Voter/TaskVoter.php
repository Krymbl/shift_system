<?php

declare(strict_types=1);

namespace App\Task\Voter;

use App\Identity\Entity\User;
use App\Organization\Security\EmployeeOwnershipPolicy;
use App\Organization\Voter\LocationVoter;
use App\Task\Entity\Task;
use App\Task\Security\TaskPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Task> */
final class TaskVoter extends Voter
{
    public const string MANAGE = 'task_manage';
    public const string DELETE = 'task_delete';
    public const string EXECUTE = 'task_execute';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly EmployeeOwnershipPolicy $ownership,
        private readonly TaskPolicy $policy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Task && in_array($attribute, [self::MANAGE, self::DELETE, self::EXECUTE], true);
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null
    ): bool {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }

        if ($attribute === self::EXECUTE) {
            return $this->ownership->isOwner($actor, $subject->getShift()?->getEmployee());
        }

        if (!$this->decisions->decide($token, [LocationVoter::MANAGE], $subject->getLocation())) {
            return false;
        }

        return $attribute === self::MANAGE || $this->policy->canDelete($subject);
    }
}
