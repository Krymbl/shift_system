<?php

declare(strict_types=1);

namespace App\Identity\Voter;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, User> */
final class UserVoter extends Voter
{
    public const string ACTIVATE = 'user_activate';
    public const string DEACTIVATE = 'user_deactivate';
    public const string ISSUE_FIRST_LOGIN_CODE = 'user_issue_first_login_code';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof User
            && in_array($attribute, [self::ACTIVATE, self::DEACTIVATE, self::ISSUE_FIRST_LOGIN_CODE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }

        return in_array(Role::SUPER_ADMIN->value, $actor->getRoles(), true)
            && ($attribute !== self::DEACTIVATE || $actor->getId() !== $subject->getId());
    }
}
