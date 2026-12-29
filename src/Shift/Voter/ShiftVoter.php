<?php

declare(strict_types=1);

namespace App\Shift\Voter;

use App\Identity\Entity\User;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Security\EmployeeOwnershipPolicy;
use App\Organization\Voter\LocationVoter;
use App\Shift\Entity\Shift;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Shift|EmployeeAssignment> */
final class ShiftVoter extends Voter
{
    public const string MANAGE = 'shift_manage';
    public const string REQUEST = 'shift_request';
    public const string WITHDRAW = 'shift_withdraw';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly EmployeeOwnershipPolicy $ownership,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::REQUEST => $subject instanceof EmployeeAssignment,
            self::MANAGE, self::WITHDRAW => $subject instanceof Shift,
            default => false,
        };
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

        if ($attribute === self::MANAGE) {
            $location = $subject->getEmployeeAssignment()->getDepartment()->getLocation();

            return $this->decisions->decide($token, [LocationVoter::MANAGE], $location);
        }

        return $this->ownership->isOwner($actor, $subject->getEmployee());
    }
}
