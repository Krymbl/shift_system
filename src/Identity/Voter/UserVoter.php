<?php

declare(strict_types=1);

namespace App\Identity\Voter;

use App\Identity\Entity\User;
use App\Organization\Service\EmployeeService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, User> */
final class UserVoter extends Voter
{
    public const string ACTIVATE = 'user_activate';
    public const string DEACTIVATE = 'user_deactivate';
    public const string ISSUE_FIRST_LOGIN_CODE = 'user_issue_first_login_code';
    public const string LINK_EMPLOYEE = 'user_link_employee';
    public const string LINK_CLIENT = 'user_link_client';

    public function __construct(
        private readonly EmployeeService $employeeService,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof User
            && in_array($attribute, [
                self::ACTIVATE,
                self::DEACTIVATE,
                self::ISSUE_FIRST_LOGIN_CODE,
                self::LINK_EMPLOYEE,
                self::LINK_CLIENT,
            ], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof User || $actor->isDeactivated() || !$actor->isSuperAdmin()) {
            return false;
        }

        return match ($attribute) {
            self::ACTIVATE => $subject->isDeactivated(),
            self::DEACTIVATE => !$subject->isDeactivated()
                && $actor->getId() !== $subject->getId()
                && !$this->employeeService->hasActiveEmployment($subject),
            self::ISSUE_FIRST_LOGIN_CODE => !$subject->isDeactivated()
                && $subject->isFirstLoginPending(),
            self::LINK_EMPLOYEE => !$subject->isDeactivated() && !$subject->isEmployee(),
            self::LINK_CLIENT => !$subject->isDeactivated() && !$subject->isClient(),
            default => false,
        };
    }
}
