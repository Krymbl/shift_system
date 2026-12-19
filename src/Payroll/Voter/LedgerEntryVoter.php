<?php

declare(strict_types=1);

namespace App\Payroll\Voter;

use App\Identity\Entity\User;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Security\LedgerEntryPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, LedgerEntryType|null> */
final class LedgerEntryVoter extends Voter
{
    public const string MANAGE = 'ledger_entry_manage';
    public const string CREATE = 'ledger_entry_create';

    public function __construct(
        private readonly LedgerEntryPolicy $policy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return ($attribute === self::MANAGE && $subject === null)
            || ($attribute === self::CREATE && $subject instanceof LedgerEntryType);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }

        return $attribute === self::MANAGE
            ? $this->policy->canManage($actor)
            : $this->policy->canCreate($actor, $subject);
    }
}
