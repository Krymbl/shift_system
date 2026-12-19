<?php

declare(strict_types=1);

namespace App\Organization\Voter;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Organization\Entity\Location;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Location> */
final class LocationVoter extends Voter
{
    public const string MANAGE = 'manage_location';

    public function __construct(
        private readonly EmployeeAssignmentService $assignments
    )
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MANAGE && $subject instanceof Location;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }
        if (in_array(Role::SUPER_ADMIN->value, $actor->getRoles(), true)) {
            return true;
        }
        if (!in_array(Role::ADMIN->value, $actor->getRoles(), true)) {
            return false;
        }

        return $this->assignments->canManageLocation($actor, $subject);
    }
}
