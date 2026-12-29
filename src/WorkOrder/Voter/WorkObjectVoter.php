<?php

declare(strict_types=1);

namespace App\WorkOrder\Voter;

use App\Identity\Entity\User;
use App\WorkOrder\Entity\WorkObject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, WorkObject> */
final class WorkObjectVoter extends Voter
{
    public const string CHANGE_OWNER = 'work_object_change_owner';
    public const string DELETE = 'work_object_delete';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof WorkObject
            && in_array($attribute, [self::CHANGE_OWNER, self::DELETE], true);
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $actor = $token->getUser();
        return $actor instanceof User && !$actor->isDeactivated() && $actor->isSuperAdmin();
    }
}
