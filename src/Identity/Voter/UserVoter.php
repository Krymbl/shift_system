<?php

declare(strict_types=1);

namespace App\Identity\Voter;

use App\Identity\Entity\User;
use App\Identity\Security\UserManagementPolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, User> */
final class UserVoter extends Voter
{
    public const string MANAGE = 'user_manage';
    public const string CHANGE_STATUS = 'user_change_status';
    public const string EDIT = 'user_edit';
    public const string DELETE = 'user_delete';
    public const string ACTIVATE = 'user_activate';
    public const string DEACTIVATE = 'user_deactivate';
    public const string ISSUE_FIRST_LOGIN_CODE = 'user_issue_first_login_code';
    public const string LINK_EMPLOYEE = 'user_link_employee';
    public const string LINK_CLIENT = 'user_link_client';

    public function __construct(
        private readonly UserManagementPolicy $managementPolicy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof User
            && in_array($attribute, [
                self::MANAGE,
                self::CHANGE_STATUS,
                self::EDIT,
                self::DELETE,
                self::ACTIVATE,
                self::DEACTIVATE,
                self::ISSUE_FIRST_LOGIN_CODE,
                self::LINK_EMPLOYEE,
                self::LINK_CLIENT,
            ], true);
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

        return match ($attribute) {
            self::MANAGE => $this->managementPolicy->canManage($actor, $subject),
            self::CHANGE_STATUS => $this->managementPolicy->canChangeStatus($actor, $subject),
            self::EDIT => $this->managementPolicy->canEdit($actor, $subject),
            self::DELETE => $this->managementPolicy->canDeleteAccount($actor, $subject),
            self::ACTIVATE => $this->managementPolicy->canActivate($actor, $subject),
            self::DEACTIVATE => $this->managementPolicy->canDeactivate($actor, $subject),
            self::ISSUE_FIRST_LOGIN_CODE => $this->managementPolicy->canIssueFirstLoginCode($actor, $subject),
            self::LINK_EMPLOYEE => $this->managementPolicy->canLinkEmployee($actor, $subject),
            self::LINK_CLIENT => $this->managementPolicy->canLinkClient($actor, $subject),
            default => false,
        };
    }
}
