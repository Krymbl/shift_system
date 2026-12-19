<?php

declare(strict_types=1);

namespace App\Payroll\Voter;

use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Security\LedgerEntryPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, LedgerEntryType|Employee|null> */
final class LedgerEntryVoter extends Voter
{
    public const string MANAGE = 'ledger_entry_manage';
    public const string CREATE = 'ledger_entry_create';
    public const string CREATE_FOR_EMPLOYEE = 'ledger_entry_create_for_employee';

    public function __construct(
        private readonly LedgerEntryPolicy $policy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::MANAGE => $subject === null,
            self::CREATE => $subject instanceof LedgerEntryType,
            self::CREATE_FOR_EMPLOYEE => $subject instanceof Employee,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }

        return match ($attribute) {
            self::MANAGE => $this->policy->canManage($actor),
            self::CREATE => $this->policy->canCreate($actor, $subject),
            self::CREATE_FOR_EMPLOYEE => $this->policy->canCreateForEmployee($actor, $subject),
            default => false,
        };
    }
}
