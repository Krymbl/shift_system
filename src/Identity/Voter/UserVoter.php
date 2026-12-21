<?php

declare(strict_types=1);

namespace App\Identity\Voter;

use App\Identity\Entity\User;
use App\Identity\Security\UserEditPolicy;
use App\Identity\Service\UserService;
use App\Organization\Service\EmployeeService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, User> */
final class UserVoter extends Voter
{
    public const string EDIT = 'user_edit';
    public const string DELETE = 'user_delete';
    public const string ACTIVATE = 'user_activate';
    public const string DEACTIVATE = 'user_deactivate';
    public const string ISSUE_FIRST_LOGIN_CODE = 'user_issue_first_login_code';
    public const string LINK_EMPLOYEE = 'user_link_employee';
    public const string LINK_CLIENT = 'user_link_client';

    public function __construct(
        private readonly UserEditPolicy $editPolicy,
        private readonly EmployeeService $employeeService,
        private readonly UserService $userService,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof User
            && in_array($attribute, [
                self::EDIT,
                self::DELETE,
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
        if (!$actor instanceof User || $actor->isDeactivated()) {
            return false;
        }

        if ($attribute === self::EDIT) {
            return $this->editPolicy->canEdit($actor, $subject);
        }
        if (!$actor->isSuperAdmin()) {
            return false;
        }

        return match ($attribute) {
            self::DELETE => $actor->getId() !== $subject->getId()
                && $subject->isFirstLoginPending() && !$this->userService->hasRelatedData($subject),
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
