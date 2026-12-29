<?php

declare(strict_types=1);

namespace App\Customer\Voter;

use App\Customer\Entity\Client;
use App\Identity\Entity\User;
use App\Identity\Security\UserManagementPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Client> */
final class ClientVoter extends Voter
{
    public const string DELETE = 'client_delete';

    public function __construct(
        private readonly UserManagementPolicy $managementPolicy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::DELETE && $subject instanceof Client;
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

        return $this->managementPolicy->canDeleteProfile($actor, $subject->getUser());
    }
}
